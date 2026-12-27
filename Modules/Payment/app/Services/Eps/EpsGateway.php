<?php

namespace Modules\Payment\Services\Eps;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Transport for the EPS (eps.com.bd) hosted checkout. It never decides order state.
 */
class EpsGateway
{
    private const SANDBOX_URL = 'https://sandboxpgapi.eps.com.bd/v1';

    private const LIVE_URL = 'https://pgapi.eps.com.bd/v1';

    public function __construct(private readonly EpsConfiguration $configuration) {}

    /**
     * Determine whether the panel has a complete, enabled account.
     */
    public function isConfigured(): bool
    {
        return $this->configuration->isReady();
    }

    /**
     * Get the account new payments use.
     */
    public function environment(): string
    {
        return $this->configuration->environment();
    }

    /**
     * Prove that the saved user name, password and hash key are accepted.
     *
     * @throws EpsException
     */
    public function testConnection(string $environment): void
    {
        $missing = $this->configuration->missing($environment);

        if ($missing) {
            throw new EpsException(__('setting::settings.eps_incomplete'));
        }

        try {
            $this->token($environment);
        } catch (ConnectionException) {
            throw new EpsException('EPS is unreachable.');
        }
    }

    /**
     * Create a hosted checkout and return the address the guest must open.
     *
     * @param  array{merchant_transaction_id: string, order_reference: string, amount: float, return_url: string, customer: array<string, string>, ip: string|null}  $data
     * @return array{redirect_url: string, gateway_transaction_id: string|null}
     *
     * @throws EpsException
     */
    public function initialize(string $environment, array $data): array
    {
        $customer = $data['customer'];
        $productName = 'Order '.$data['order_reference'];

        $body = $this->send($environment, $data['merchant_transaction_id'], fn (PendingRequest $http) => $http->post('/EPSEngine/InitializeEPS', [
            'merchantId' => $this->configuration->get($environment, 'merchant_id'),
            'storeId' => $this->configuration->get($environment, 'store_id'),
            // EPS accepts each order number once, so every attempt needs its own.
            'CustomerOrderId' => $data['order_reference'].'-'.substr($data['merchant_transaction_id'], -6),
            'merchantTransactionId' => $data['merchant_transaction_id'],
            'transactionTypeId' => 1,
            'financialEntityId' => 0,
            'transitionStatusId' => 0,
            'totalAmount' => $data['amount'],
            'ipAddress' => $data['ip'],
            'version' => '1',
            'successUrl' => $data['return_url'].'/success',
            'failUrl' => $data['return_url'].'/fail',
            'cancelUrl' => $data['return_url'].'/cancel',
            'customerName' => $customer['name'],
            'customerEmail' => $customer['email'],
            'CustomerAddress' => $customer['address'],
            'CustomerCity' => $customer['city'],
            'CustomerState' => $customer['city'],
            'CustomerPostcode' => $customer['postcode'],
            'CustomerCountry' => 'BD',
            'CustomerPhone' => $customer['phone'],
            'ShippingMethod' => 'NO',
            'NoOfItem' => '1',
            'productName' => $productName,
            'productProfile' => 'general',
            'productCategory' => 'Food',
            'ProductList' => [[
                'ProductName' => $productName,
                'NoOfItem' => '1',
                'ProductProfile' => 'general',
                'ProductCategory' => 'Food',
                'ProductPrice' => (string) $data['amount'],
            ]],
        ]));

        $redirectUrl = $body['RedirectURL'] ?? null;

        // The guest's browser follows this address, so only an encrypted gateway page is acceptable.
        if (! is_string($redirectUrl) || ! str_starts_with($redirectUrl, 'https://')) {
            throw new EpsException('EPS rejected the checkout: '.($body['ErrorMessage'] ?? 'no redirect address'));
        }

        return [
            'redirect_url' => $redirectUrl,
            'gateway_transaction_id' => $body['TransactionId'] ?? null,
        ];
    }

    /**
     * Ask EPS for the authoritative state of one checkout.
     *
     * @return array{status: string, merchant_transaction_id: string|null, gateway_transaction_id: string|null, amount: string|null, financial_entity: string|null}
     *
     * @throws EpsException
     */
    public function verify(string $environment, string $merchantTransactionId): array
    {
        $body = $this->send($environment, $merchantTransactionId, fn (PendingRequest $http) => $http->get(
            '/EPSEngine/CheckMerchantTransactionStatus',
            ['merchantTransactionId' => $merchantTransactionId],
        ));

        return [
            'status' => strtolower(trim((string) ($body['Status'] ?? ''))),
            'merchant_transaction_id' => $body['MerchantTransactionId'] ?? null,
            'gateway_transaction_id' => $body['EpsTransactionId'] ?? $body['EPSTransactionId'] ?? null,
            'amount' => isset($body['TotalAmount']) ? str_replace(',', '', (string) $body['TotalAmount']) : null,
            'financial_entity' => $body['FinancialEntity'] ?? null,
        ];
    }

    /**
     * Send one authenticated request signed for the given transaction.
     *
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     *
     * @throws EpsException
     */
    private function send(string $environment, string $signedValue, callable $request): array
    {
        try {
            $response = $request($this->http($environment, $signedValue)->withToken($this->token($environment)));
        } catch (ConnectionException) {
            throw new EpsException('EPS is unreachable.');
        }

        return $this->body($response);
    }

    /**
     * Get a short-lived access token. It is not cached because EPS does not document reuse limits.
     *
     * @throws ConnectionException|EpsException
     */
    private function token(string $environment): string
    {
        $username = $this->configuration->get($environment, 'username');
        $token = $this->body($this->http($environment, $username)->post('/Auth/GetToken', [
            'userName' => $username,
            'password' => $this->configuration->get($environment, 'password'),
        ]))['token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new EpsException('EPS rejected the merchant credentials.');
        }

        return $token;
    }

    /**
     * Build a client carrying the EPS request signature.
     */
    private function http(string $environment, string $signedValue): PendingRequest
    {
        $signature = base64_encode(hash_hmac('sha512', $signedValue, $this->configuration->get($environment, 'hash_key'), true));

        return Http::baseUrl($environment === EpsConfiguration::LIVE ? self::LIVE_URL : self::SANDBOX_URL)
            ->acceptJson()
            ->withHeaders(['x-hash' => $signature])
            ->connectTimeout(5)
            ->timeout(20);
    }

    /**
     * Read a successful JSON object without exposing credentials from a failed response.
     *
     * @return array<string, mixed>
     *
     * @throws EpsException
     */
    private function body(Response $response): array
    {
        $body = $response->json();

        if (! $response->successful() || ! is_array($body)) {
            throw new EpsException('EPS answered with HTTP '.$response->status().'.');
        }

        return $body;
    }
}

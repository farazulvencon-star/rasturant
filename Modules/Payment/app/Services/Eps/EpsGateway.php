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

    /**
     * Determine whether every merchant credential is present and the gateway is switched on.
     */
    public function isConfigured(): bool
    {
        if (! config('payment.eps.enabled')) {
            return false;
        }

        foreach (['merchant_id', 'store_id', 'username', 'password', 'hash_key'] as $key) {
            if (blank(config("payment.eps.$key"))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Create a hosted checkout and return the address the guest must open.
     *
     * @param  array{merchant_transaction_id: string, order_reference: string, amount: float, return_url: string, customer: array<string, string>, ip: string|null}  $data
     * @return array{redirect_url: string, gateway_transaction_id: string|null}
     *
     * @throws EpsException
     */
    public function initialize(array $data): array
    {
        $customer = $data['customer'];
        $productName = 'Order '.$data['order_reference'];

        $body = $this->send($data['merchant_transaction_id'], fn (PendingRequest $http) => $http->post('/EPSEngine/InitializeEPS', [
            'merchantId' => config('payment.eps.merchant_id'),
            'storeId' => config('payment.eps.store_id'),
            'CustomerOrderId' => $data['order_reference'],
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
    public function verify(string $merchantTransactionId): array
    {
        $body = $this->send($merchantTransactionId, fn (PendingRequest $http) => $http->get(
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
    private function send(string $signedValue, callable $request): array
    {
        try {
            $response = $request($this->http($signedValue)->withToken($this->token()));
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
    private function token(): string
    {
        $username = (string) config('payment.eps.username');
        $token = $this->body($this->http($username)->post('/Auth/GetToken', [
            'userName' => $username,
            'password' => config('payment.eps.password'),
        ]))['token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new EpsException('EPS rejected the merchant credentials.');
        }

        return $token;
    }

    /**
     * Build a client carrying the EPS request signature.
     */
    private function http(string $signedValue): PendingRequest
    {
        $signature = base64_encode(hash_hmac('sha512', $signedValue, (string) config('payment.eps.hash_key'), true));

        return Http::baseUrl(config('payment.eps.sandbox') ? self::SANDBOX_URL : self::LIVE_URL)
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

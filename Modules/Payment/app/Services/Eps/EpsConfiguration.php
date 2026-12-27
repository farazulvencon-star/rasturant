<?php

namespace Modules\Payment\Services\Eps;

/**
 * EPS merchant account entered in the settings panel. Live and sandbox accounts are kept apart so
 * a payment started before a mode change can still be verified against its own account.
 */
class EpsConfiguration
{
    public const LIVE = 'live';

    public const SANDBOX = 'sandbox';

    public const ENVIRONMENTS = [self::LIVE, self::SANDBOX];

    public const FIELDS = ['merchant_id', 'store_id', 'username', 'password', 'hash_key'];

    /** Stored encrypted and never returned by an API. */
    public const SECRETS = ['password', 'hash_key'];

    /**
     * Determine whether guests may be sent to EPS now.
     */
    public function isReady(): bool
    {
        return (bool) setting('eps_enabled', false) && $this->missing($this->environment()) === [];
    }

    /**
     * Get the account used for new payments. Anything but an explicit live choice is a test.
     */
    public function environment(): string
    {
        return setting('eps_environment') === self::LIVE ? self::LIVE : self::SANDBOX;
    }

    /**
     * Get one credential of an account.
     */
    public function get(string $environment, string $field): string
    {
        return trim((string) setting(self::key($environment, $field)));
    }

    /**
     * Get the credentials an account still needs.
     *
     * @return list<string>
     */
    public function missing(string $environment): array
    {
        return array_values(array_filter(
            self::FIELDS,
            fn (string $field) => $this->get($environment, $field) === '',
        ));
    }

    /**
     * Get the setting key of a credential.
     */
    public static function key(string $environment, string $field): string
    {
        return "eps_{$environment}_$field";
    }
}

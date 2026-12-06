<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel;

use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidConnection;
use SensitiveParameter;

/**
 * The settings of one connection: its own values over the shared ones in config/whatsapp.php.
 */
final readonly class ConnectionSettings
{
    public function __construct(
        #[SensitiveParameter]
        public string $accessToken,
        public string $phoneNumberId,
        public ?string $businessAccountId,
        public ?string $appId,
        public string $apiVersion,
        public float $timeout,
        public float $connectTimeout,
    ) {}

    /**
     * @param  array<array-key, mixed>  $settings
     * @param  string|null  $name  the connection's name, or null for one built with WhatsApp::build()
     */
    public static function from(#[SensitiveParameter] array $settings, ?string $name = null): self
    {
        $http = $settings['http'] ?? [];

        if (! is_array($http)) {
            throw InvalidConnection::invalid($name, 'http', 'an array');
        }

        return new self(
            self::required($settings, 'access_token', $name),
            self::required($settings, 'phone_number_id', $name),
            self::optional($settings, 'business_account_id', $name),
            self::optional($settings, 'app_id', $name),
            self::required($settings, 'api_version', $name),
            self::seconds($http, 'timeout', $name),
            self::seconds($http, 'connect_timeout', $name),
        );
    }

    /**
     * @param  array<array-key, mixed>  $settings
     */
    private static function required(array $settings, string $key, ?string $name): string
    {
        return self::optional($settings, $key, $name) ?? throw InvalidConnection::missing($name, $key);
    }

    /**
     * @param  array<array-key, mixed>  $settings
     */
    private static function optional(array $settings, string $key, ?string $name): ?string
    {
        $value = $settings[$key] ?? null;

        if (is_int($value)) {
            return (string) $value;
        }

        if ($value !== null && ! is_string($value)) {
            throw InvalidConnection::invalid($name, $key, 'a string');
        }

        return $value === null || trim($value) === '' ? null : trim($value);
    }

    /**
     * @param  array<array-key, mixed>  $http
     */
    private static function seconds(array $http, string $key, ?string $name): float
    {
        $value = $http[$key] ?? null;

        if ((! is_int($value) && ! is_float($value)) || $value <= 0) {
            throw InvalidConnection::invalid($name, "http.{$key}", 'a number of seconds above 0');
        }

        return (float) $value;
    }
}

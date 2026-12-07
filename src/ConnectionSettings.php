<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel;

use KeruStudio\WhatsAppCloudApi\Laravel\Support\Settings;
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
        $read = new Settings($settings, $name === null ? 'The WhatsApp connection built with WhatsApp::build()' : "The WhatsApp connection [{$name}]");

        return new self(
            $read->required('access_token'),
            $read->required('phone_number_id'),
            $read->optional('business_account_id'),
            $read->optional('app_id'),
            $read->required('api_version'),
            $read->seconds('timeout'),
            $read->seconds('connect_timeout'),
        );
    }
}

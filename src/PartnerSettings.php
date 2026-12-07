<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel;

use KeruStudio\WhatsAppCloudApi\Laravel\Support\Settings;
use SensitiveParameter;

/**
 * The partner client's settings: its own values in config/whatsapp.php over the shared app
 * ID, app secret, API version and HTTP timeouts.
 */
final readonly class PartnerSettings
{
    public function __construct(
        #[SensitiveParameter] public string $accessToken,
        public ?string $appId,
        #[SensitiveParameter] public ?string $appSecret,
        public ?string $businessId,
        public string $apiVersion,
        public float $timeout,
        public float $connectTimeout,
    ) {}

    /**
     * @param  array<array-key, mixed>  $settings
     */
    public static function from(#[SensitiveParameter] array $settings): self
    {
        $read = new Settings($settings, 'The WhatsApp partner client');

        return new self(
            $read->required('access_token'),
            $read->optional('app_id'),
            $read->optional('app_secret'),
            $read->optional('business_id'),
            $read->required('api_version'),
            $read->seconds('timeout'),
            $read->seconds('connect_timeout'),
        );
    }
}

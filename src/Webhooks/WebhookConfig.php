<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Webhooks;

use Illuminate\Contracts\Config\Repository;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidWebhookConfiguration;

/**
 * The webhook settings in config/whatsapp.php, each checked when it is needed.
 */
final readonly class WebhookConfig
{
    public function __construct(private Repository $config) {}

    public function verifyToken(): string
    {
        return $this->string('verify_token') ?? throw InvalidWebhookConfiguration::missing('verify_token', 'WHATSAPP_WEBHOOK_VERIFY_TOKEN');
    }

    /**
     * The app secret, then any previous secrets still accepted while rotating it.
     *
     * @return non-empty-list<string>
     */
    public function appSecrets(): array
    {
        $secrets = [$this->string('app_secret') ?? throw InvalidWebhookConfiguration::missing('app_secret', 'WHATSAPP_APP_SECRET')];
        $previous = $this->config->get('whatsapp.webhook.previous_app_secrets', []);

        if (! is_array($previous)) {
            throw InvalidWebhookConfiguration::invalid('previous_app_secrets', 'a list of secrets');
        }

        foreach ($previous as $secret) {
            if (! is_string($secret) || $secret === '') {
                throw InvalidWebhookConfiguration::invalid('previous_app_secrets', 'a list of secrets');
            }

            $secrets[] = $secret;
        }

        return $secrets;
    }

    public function routesFile(): ?string
    {
        return $this->string('routes');
    }

    public function queueConnection(): ?string
    {
        return $this->string('queue.connection');
    }

    public function queueName(): ?string
    {
        return $this->string('queue.name');
    }

    public function cacheStore(): ?string
    {
        return $this->string('cache.store');
    }

    public function cacheSeconds(): int
    {
        $seconds = $this->config->get('whatsapp.webhook.cache.ttl');

        if (! is_int($seconds) || $seconds <= 0) {
            throw InvalidWebhookConfiguration::invalid('cache.ttl', 'a number of seconds above 0');
        }

        return $seconds;
    }

    private function string(string $key): ?string
    {
        $value = $this->config->get("whatsapp.webhook.{$key}");

        if ($value !== null && ! is_string($value)) {
            throw InvalidWebhookConfiguration::invalid($key, 'a string');
        }

        return $value === null || trim($value) === '' ? null : $value;
    }
}

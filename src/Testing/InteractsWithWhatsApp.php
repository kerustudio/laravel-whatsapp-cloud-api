<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Testing;

use Illuminate\Container\Container;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Testing\TestResponse;
use KeruStudio\WhatsAppCloudApi\Identity\Group;
use KeruStudio\WhatsAppCloudApi\Identity\User;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\UpdateHandler;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\WebhookConfig;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppManager;
use KeruStudio\WhatsAppCloudApi\Webhooks\Notification;
use KeruStudio\WhatsAppCloudApi\Webhooks\Webhook;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receive WhatsApp messages in your Laravel tests.
 *
 * @mixin TestCase
 */
trait InteractsWithWhatsApp
{
    /**
     * Handles a message as if a user sent it: its route or expected reply runs and its events
     * fire, at once and without the webhook's signature check, queue or duplicate check.
     *
     * @param  string|array<string, mixed>  $message  A text body, or a message object as in Meta's webhook.
     * @param  User|string  $from  The sender's phone number, or a user with a phone number, BSUID or both.
     * @param  string|null  $to  The business phone number ID it came to; the default connection's when null.
     */
    protected function receiveWhatsApp(
        string|array $message,
        User|string $from = WebhookPayload::SENDER,
        ?string $to = null,
        Group|string|null $group = null,
    ): static {
        $to ??= Container::getInstance()->make(WhatsAppManager::class)->connection()->phoneNumberId();
        $notification = Notification::from(WebhookPayload::message($message, $from, $to, $group));

        foreach ($notification->changes() as $change) {
            foreach ($change->updates() as $update) {
                Container::getInstance()->make(UpdateHandler::class)->handle($update, $change->phoneNumberId());
            }
        }

        return $this;
    }

    /**
     * Posts a webhook payload, signed with your app secret, to the webhook route: the whole
     * way Meta's deliveries take, queue included.
     *
     * @param  array<string, mixed>  $payload  Such as `WebhookPayload::message('menu', ...)`.
     * @param  string|null  $uri  The webhook route's when null.
     * @return TestResponse<Response>
     */
    protected function receiveWhatsAppWebhook(array $payload, ?string $uri = null): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $secret = Container::getInstance()->make(WebhookConfig::class)->appSecrets()[0];

        return $this->call('POST', $uri ?? Container::getInstance()->make(UrlGenerator::class)->route('whatsapp.webhook'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_'.strtoupper(str_replace('-', '_', Webhook::SIGNATURE_HEADER)) => 'sha256='.hash_hmac('sha256', $body, $secret),
        ], content: $body);
    }
}

<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Http\Controllers;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use KeruStudio\WhatsAppCloudApi\Exceptions\InvalidWebhook;
use KeruStudio\WhatsAppCloudApi\Laravel\Jobs\HandleWhatsAppUpdate;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\ReceivedUpdates;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\WebhookConfig;
use KeruStudio\WhatsAppCloudApi\Webhooks\Webhook;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Throwable;

/**
 * Meta's webhook endpoint: answers the verification request, and queues each new update.
 */
final readonly class WebhookController
{
    public function __construct(
        private WebhookConfig $config,
        private ReceivedUpdates $received,
        private Dispatcher $bus,
    ) {}

    public function verify(Request $request): Response
    {
        $verifyToken = $this->config->verifyToken();

        try {
            $challenge = Webhook::challenge($request->query->all(), $verifyToken);
        } catch (InvalidWebhook $exception) {
            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        }

        return new Response($challenge, Response::HTTP_OK, ['Content-Type' => 'text/plain']);
    }

    /**
     * Updates Meta sent before are skipped. When an update can't be queued, or fails while
     * handled in the request, it is released so Meta's retry is handled.
     */
    public function receive(Request $request): Response
    {
        try {
            $notification = Webhook::parse($request->getContent());
        } catch (InvalidWebhook $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        foreach ($notification->changes() as $change) {
            foreach ($change->updates() as $update) {
                if (! $this->received->claim($update)) {
                    continue;
                }

                try {
                    $this->bus->dispatch(
                        (new HandleWhatsAppUpdate($update, $change->phoneNumberId()))
                            ->onConnection($this->config->queueConnection())
                            ->onQueue($this->config->queueName()),
                    );
                } catch (Throwable $exception) {
                    $this->received->release($update);

                    throw $exception;
                }
            }
        }

        return new Response('', Response::HTTP_OK);
    }
}

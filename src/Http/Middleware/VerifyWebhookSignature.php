<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\WebhookConfig;
use KeruStudio\WhatsAppCloudApi\Webhooks\Webhook;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Lets through only requests signed by your Meta app, checking the X-Hub-Signature-256
 * header against the app secret and any previous secrets still accepted.
 */
final readonly class VerifyWebhookSignature
{
    public function __construct(private WebhookConfig $config) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $signature = $request->headers->get(Webhook::SIGNATURE_HEADER);

        foreach ($this->config->appSecrets() as $secret) {
            if (Webhook::hasValidSignature($request->getContent(), $signature, $secret)) {
                return $next($request);
            }
        }

        throw new AccessDeniedHttpException('The WhatsApp webhook signature is missing or wrong.');
    }
}

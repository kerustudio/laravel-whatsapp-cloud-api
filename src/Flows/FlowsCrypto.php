<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Flows;

use Illuminate\Contracts\Foundation\Application;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\FlowsCryptoMissing;
use KeruStudio\WhatsAppFlowsCrypto\Laravel\WhatsAppFlowsCryptoServiceProvider;

/**
 * Flow endpoints need kerustudio/laravel-whatsapp-flows-crypto, which this package only
 * suggests. It counts as installed once its service provider is loaded, as Laravel's
 * package discovery does on install.
 */
final readonly class FlowsCrypto
{
    public function __construct(private Application $app) {}

    public function isInstalled(): bool
    {
        return class_exists(WhatsAppFlowsCryptoServiceProvider::class)
            && $this->app->getProviders(WhatsAppFlowsCryptoServiceProvider::class) !== [];
    }

    public function ensureInstalled(): void
    {
        if (! $this->isInstalled()) {
            throw FlowsCryptoMissing::forEndpoints();
        }
    }
}

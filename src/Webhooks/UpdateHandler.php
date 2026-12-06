<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Webhooks;

use Illuminate\Contracts\Events\Dispatcher;
use KeruStudio\WhatsAppCloudApi\Laravel\Routing\UpdateRoutes;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppManager;
use KeruStudio\WhatsAppCloudApi\Webhooks\Update;

/**
 * Sends an update to its route, then fires it as an event, with the facade and injected
 * clients sending from the business number the update came to.
 */
final readonly class UpdateHandler
{
    public function __construct(
        private WhatsAppManager $whatsapp,
        private UpdateRoutes $routes,
        private Dispatcher $events,
    ) {}

    public function handle(Update $update, ?string $phoneNumberId = null): void
    {
        $this->whatsapp->within($this->whatsapp->forPhoneNumber($phoneNumberId), function () use ($update): void {
            $this->routes->dispatch($update);
            $this->events->dispatch($update);
        });
    }
}

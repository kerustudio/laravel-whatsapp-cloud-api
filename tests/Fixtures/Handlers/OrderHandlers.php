<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Handlers;

use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\IncomingMessage;

final class OrderHandlers
{
    public function track(IncomingMessage $message, string $order): void
    {
        WhatsApp::messages()->send(Text::to($message->chat())->body("Order {$order} is on its way."));
    }
}

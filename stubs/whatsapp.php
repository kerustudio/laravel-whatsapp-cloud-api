<?php

declare(strict_types=1);

use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Routing\Filter;

/*
|--------------------------------------------------------------------------
| WhatsApp Routes
|--------------------------------------------------------------------------
|
| Each update Meta sends to your webhook goes to the first route here that
| matches it. Handlers are called like controller actions, so they can ask
| for the message and any service. Replies sent through the facade or an
| injected client go out from the number the message came to.
|
*/

// WhatsApp::text('menu', App\WhatsApp\ShowMenu::class)->direct();

// WhatsApp::matches('/^track (?<order>A\d+)$/i', App\WhatsApp\TrackOrder::class);

// WhatsApp::button('confirm_*', App\WhatsApp\ConfirmBooking::class);

// WhatsApp::on(Filter::media(), App\WhatsApp\ReceivePhoto::class);

// WhatsApp::fallback(App\WhatsApp\SendHelp::class);

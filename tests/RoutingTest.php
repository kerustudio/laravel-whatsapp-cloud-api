<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Jobs\HandleWhatsAppUpdate;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Handlers\DeclineCalls;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Handlers\OrderHandlers;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Handlers\ShowMenu;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Routing\Filter;
use KeruStudio\WhatsAppCloudApi\Webhooks\Calls\CallConnected;
use KeruStudio\WhatsAppCloudApi\Webhooks\Calls\CallEvent;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\ButtonReply;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\IncomingMessage;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\TextMessage;
use KeruStudio\WhatsAppCloudApi\Webhooks\Templates\TemplateStatusUpdate;
use KeruStudio\WhatsAppCloudApi\Webhooks\Update;
use KeruStudio\WhatsAppCloudApi\Webhooks\Webhook;

it('calls handler classes through the container', function (): void {
    WhatsApp::fake();
    WhatsApp::text('Is this still available?', ShowMenu::class);

    postWebhook(webhookFixture('text-4'))->assertOk();

    WhatsApp::assertSent(Text::class, static fn (Text $text): bool => $text->getBody() === 'Here is our menu.');
});

it('passes named captures by name to handler methods', function (): void {
    WhatsApp::fake();
    WhatsApp::matches('/^is (?<order>\w+) still available\?$/i', [OrderHandlers::class, 'track']);

    postWebhook(webhookFixture('text-4'))->assertOk();

    WhatsApp::assertSent(Text::class, static fn (Text $text): bool => $text->getBody() === 'Order this is on its way.');
});

it('replies from the number the message came to', function (): void {
    WhatsApp::fake();
    WhatsApp::text('Is this still available?', ShowMenu::class);

    postWebhook(webhookFixture('text-4', phoneNumberId: '106540352242923'))->assertOk();

    WhatsApp::assertNothingSent();
    WhatsApp::connection('support')->assertSent(Text::class);
});

it('asks your resolver for numbers that aren\'t configured, such as a tenant\'s', function (): void {
    WhatsApp::fake();
    WhatsApp::resolvePhoneNumberUsing(static fn (string $phoneNumberId): ClientContract => WhatsApp::build([
        'access_token' => 'tenant-token',
        'phone_number_id' => $phoneNumberId,
    ]));
    WhatsApp::text('Is this still available?', ShowMenu::class);

    postWebhook(webhookFixture('text-4', phoneNumberId: '106540352242999'))->assertOk();

    WhatsApp::assertNothingSent();
    WhatsApp::build(['access_token' => 'tenant-token', 'phone_number_id' => '106540352242999'])->assertSent(Text::class);
});

it('sends to the first matching route and gives the rest to the fallback', function (): void {
    $handled = [];
    WhatsApp::button('cancel-*', static function (ButtonReply $reply) use (&$handled): void {
        $handled[] = 'button';
    });
    WhatsApp::on(Filter::message(), static function () use (&$handled): void {
        $handled[] = 'too late';
    });
    WhatsApp::fallback(static function (IncomingMessage $message) use (&$handled): void {
        $handled[] = 'fallback';
    });

    postWebhook(webhookFixture('interactive-button-reply'))->assertOk();
    postWebhook(webhookFixture('message-template-status-update'))->assertOk();

    expect($handled)->toBe(['button']);
});

it('narrows a route with the methods chained after it', function (): void {
    $handled = [];
    WhatsApp::on(Filter::message(), static function (TextMessage $message) use (&$handled): void {
        $handled[] = $message->body;
    })->direct();

    postWebhook(webhookFixture('text'))->assertOk();
    postWebhook(webhookFixture('text-4'))->assertOk();

    expect($handled)->toBe(['Is this still available?']);
});

it('fires every update as an event', function (): void {
    Event::fake([TextMessage::class, TemplateStatusUpdate::class]);

    postWebhook(webhookFixture('text-4'))->assertOk();
    postWebhook(webhookFixture('message-template-status-update'))->assertOk();

    Event::assertDispatched(TextMessage::class, static fn (TextMessage $message): bool => $message->body === 'Is this still available?');
    Event::assertDispatched(TemplateStatusUpdate::class, static fn (TemplateStatusUpdate $update): bool => $update->isApproved());
});

it('loads routes/whatsapp.php when the first update arrives', function (): void {
    WhatsApp::fake();
    config(['whatsapp.webhook.routes' => __DIR__.'/Fixtures/routes/whatsapp.php']);

    postWebhook(webhookFixture('text-4'))->assertOk();

    WhatsApp::assertSent(Text::class, static fn (Text $text): bool => $text->getBody() === 'Here is our menu.');
});

it('restores the current client after handling, even when the handler fails', function (): void {
    WhatsApp::fake();
    $default = WhatsApp::current();

    expect(fn () => WhatsApp::within(WhatsApp::connection('support'), static fn (): never => throw new RuntimeException('Failed.')))
        ->toThrow(RuntimeException::class)
        ->and(WhatsApp::current())->toBe($default);
});

it('queues updates that survive serialization', function (): void {
    WhatsApp::fake();
    WhatsApp::text('Is this still available?', ShowMenu::class);
    $update = Webhook::parse(webhookFixture('text-4'))->updates()[0];

    $job = unserialize(serialize(new HandleWhatsAppUpdate($update, '106540352242923')));
    assert($job instanceof HandleWhatsAppUpdate);
    app()->call($job->handle(...));

    expect($job->update)->toBeInstanceOf(Update::class)->dedupeKey()->toBe($update->dedupeKey());
    WhatsApp::connection('support')->assertSent(Text::class);
});

it('routes call events, answering from the number that was called', function (): void {
    WhatsApp::fake();
    WhatsApp::call(CallConnected::class, DeclineCalls::class);

    postWebhook(webhookFixture('call-connect', '106540352242923'))->assertOk();

    WhatsApp::connection('support')->calls()->assertRejected('wacid.ABGGFjFVU2AfAgo6V-Hc5eCgK5Gh');
});

it('routes every call event when no class is given', function (): void {
    WhatsApp::fake();
    $events = [];
    WhatsApp::call([], static function (CallEvent $event) use (&$events): void {
        $events[] = $event->event();
    });

    postWebhook(webhookFixture('call-connect'))->assertOk();

    expect($events)->toBe(['connect']);
});

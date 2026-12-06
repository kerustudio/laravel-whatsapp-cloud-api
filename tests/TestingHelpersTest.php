<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use KeruStudio\WhatsAppCloudApi\Identity\Group;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Testing\WebhookPayload;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\ImageMessage;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\TextMessage;

it('receives a text from the default sender at the default number', function (): void {
    WhatsApp::fake();
    WhatsApp::text('menu', static fn (TextMessage $message) => WhatsApp::messages()->send(Text::to($message->chat())->body('Here is our menu.')));

    $this->receiveWhatsApp('menu');

    WhatsApp::assertSentTo('+16505551234', Text::class);
});

it('receives any message type, sender, group and number', function (): void {
    WhatsApp::fake();
    Event::fake([ImageMessage::class]);

    $this->receiveWhatsApp(
        ['type' => 'image', 'image' => ['id' => '1479537139650973', 'mime_type' => 'image/jpeg', 'caption' => 'Our table']],
        from: '+256772123456',
        to: '106540352242923',
        group: 'Y2FwaV9ncm91cDox',
    );

    Event::assertDispatched(ImageMessage::class, static fn (ImageMessage $image): bool => $image->from?->phone === '256772123456'
        && $image->group?->id === 'Y2FwaV9ncm91cDox'
        && $image->chat() instanceof Group);
});

it('posts a signed webhook through the whole pipeline', function (): void {
    WhatsApp::fake();
    WhatsApp::text('menu', static fn (TextMessage $message) => WhatsApp::messages()->send(Text::to($message->chat())->body('Here is our menu.')));

    $this->receiveWhatsAppWebhook(WebhookPayload::message('menu', from: '+16505551234', to: '106540352242922'))->assertOk();

    WhatsApp::assertSent(Text::class);
});

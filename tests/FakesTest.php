<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\MessagesContract;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidConnection;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Messages\Template;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Testing\ClientFake;

it('records messages instead of sending them', function (): void {
    Http::fake();
    $fake = WhatsApp::fake();

    WhatsApp::messages()->send(Text::to('+16505551234')->body('Your table is ready.'));

    expect($fake)->toBeInstanceOf(ClientFake::class);
    WhatsApp::assertSent(Text::class, fn (Text $text): bool => $text->getBody() === 'Your table is ready.');
    WhatsApp::assertSentTo('+16505551234');
    Http::assertNothingSent();
});

it('fakes each connection on its own, with its phone number', function (): void {
    WhatsApp::fake();

    WhatsApp::connection('support')->messages()->send(Template::to('+16505551234')->name('ticket_update', 'en_US'));

    WhatsApp::assertNothingSent();
    WhatsApp::connection('support')->assertSent(Template::class, fn (Template $template): bool => $template->getName() === 'ticket_update');
    expect(WhatsApp::connection('support')->phoneNumberId())->toBe('106540352242923');
});

it('fakes built clients by phone number', function (): void {
    WhatsApp::fake();

    WhatsApp::build(['access_token' => 'tenant-token', 'phone_number_id' => '106540352242999'])
        ->messages()->send(Text::to('+16505551234')->body('Hi'));

    $tenant = WhatsApp::build(['access_token' => 'tenant-token', 'phone_number_id' => '106540352242999']);

    expect($tenant)->toBeInstanceOf(ClientFake::class)
        ->phoneNumberId()->toBe('106540352242999');
    $tenant->assertSent(Text::class);
});

it('resolves the fake from the container', function (): void {
    $fake = WhatsApp::fake();

    expect(app(ClientContract::class))->toBe($fake)
        ->and(app(MessagesContract::class))->toBe($fake->messages());
});

it('still refuses undefined connections while faking', function (): void {
    WhatsApp::fake();

    expect(fn () => WhatsApp::connection('sales'))->toThrow(InvalidConnection::class);
});

it('starts every fake afresh', function (): void {
    WhatsApp::fake();
    WhatsApp::messages()->send(Text::to('+16505551234')->body('Hi'));
    WhatsApp::build(['access_token' => 'tenant-token', 'phone_number_id' => '106540352242999'])
        ->messages()->send(Text::to('+16505551234')->body('Hi'));

    WhatsApp::fake();

    WhatsApp::assertNothingSent();
    WhatsApp::build(['access_token' => 'tenant-token', 'phone_number_id' => '106540352242999'])->assertNothingSent();
});

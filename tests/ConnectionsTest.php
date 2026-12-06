<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use KeruStudio\WhatsAppCloudApi\Client;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidConnection;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Messages\Text;

it('sends from the default connection through Laravel\'s HTTP client', function (): void {
    metaAcceptsMessages();

    WhatsApp::messages()->send(Text::to('+16505551234')->body('Your table is ready.'));

    Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v27.0/106540352242922/messages'
        && $request->hasHeader('Authorization', 'Bearer main-token')
        && $request['text'] === ['body' => 'Your table is ready.']);
});

it('sends from a named connection with its own settings', function (): void {
    metaAcceptsMessages();

    WhatsApp::connection('support')->messages()->send(Text::to('+16505551234')->body('How can we help?'));

    Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v26.0/106540352242923/messages'
        && $request->hasHeader('Authorization', 'Bearer support-token'));
});

it('applies the configured timeouts', function (): void {
    config(['whatsapp.http' => ['timeout' => 12, 'connect_timeout' => 4.5]]);
    $options = [];
    Http::fake(static function (Request $request, array $sent) use (&$options) {
        $options = $sent;

        return Http::response(['messages' => [['id' => 'wamid.1']]]);
    });

    WhatsApp::messages()->send(Text::to('+16505551234')->body('Hi'));

    expect($options)->toMatchArray(['timeout' => 12.0, 'connect_timeout' => 4.5]);
});

it('gives each client its business account', function (): void {
    expect(WhatsApp::connection())->toBeInstanceOf(Client::class)
        ->businessAccountId()->toBe('102290129340398')
        ->and(WhatsApp::connection('support'))->businessAccountId()->toBeNull();
});

it('keeps one client per connection until purged', function (): void {
    $main = WhatsApp::connection();
    $support = WhatsApp::connection('support');

    expect(WhatsApp::connection('main'))->toBe($main);

    WhatsApp::purge('support');

    expect(WhatsApp::connection('support'))->not->toBe($support)
        ->and(WhatsApp::connection())->toBe($main);

    WhatsApp::purge();

    expect(WhatsApp::connection())->not->toBe($main);
});

it('switches the default connection', function (): void {
    WhatsApp::setDefaultConnection('support');

    expect(WhatsApp::getDefaultConnection())->toBe('support')
        ->and(WhatsApp::phoneNumberId())->toBe('106540352242923');
});

it('builds clients for numbers kept outside the config, such as a tenant\'s', function (): void {
    metaAcceptsMessages();

    $tenant = WhatsApp::build(['access_token' => 'tenant-token', 'phone_number_id' => '106540352242999']);
    $tenant->messages()->send(Text::to('+16505551234')->body('Hi'));

    Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v27.0/106540352242999/messages'
        && $request->hasHeader('Authorization', 'Bearer tenant-token'));
    expect(WhatsApp::build(['access_token' => 'tenant-token', 'phone_number_id' => '106540352242999']))->not->toBe($tenant);
});

it('refuses connections it can\'t use', function (Closure $connect, string $message): void {
    expect($connect)->toThrow(InvalidConnection::class, $message);
})->with([
    'undefined' => [fn () => WhatsApp::connection('sales'), 'The WhatsApp connection [sales] is not defined in config/whatsapp.php.'],
    'without a token' => [function () {
        config(['whatsapp.connections.main.access_token' => null]);

        return WhatsApp::connection();
    }, 'The WhatsApp connection [main] has no access_token.'],
    'built without a phone number' => [fn () => WhatsApp::build(['access_token' => 'tenant-token']), 'The WhatsApp connection built with WhatsApp::build() has no phone_number_id.'],
    'with no default' => [function () {
        config(['whatsapp.default' => null]);

        return WhatsApp::connection();
    }, 'The default WhatsApp connection in config/whatsapp.php must be the name of a connection.'],
    'with a bad timeout' => [function () {
        config(['whatsapp.http.timeout' => 0]);

        return WhatsApp::connection();
    }, "The WhatsApp connection [main]'s http.timeout must be a number of seconds above 0."],
]);

it('reports calls the client doesn\'t have', function (): void {
    expect(fn () => WhatsApp::sendMessage())->toThrow(BadMethodCallException::class, 'sendMessage()');
});

it('honours Laravel\'s guard against stray requests', function (): void {
    Http::preventStrayRequests();

    expect(fn () => WhatsApp::messages()->send(Text::to('+16505551234')->body('Hi')))->toThrow(StrayRequestException::class);
});

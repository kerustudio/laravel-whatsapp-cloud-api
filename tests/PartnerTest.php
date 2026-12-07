<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use KeruStudio\WhatsAppCloudApi\Contracts\PartnerClientContract;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidConnection;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\TestCase;
use KeruStudio\WhatsAppCloudApi\PartnerClient;
use KeruStudio\WhatsAppCloudApi\Testing\Partners\PartnerClientFake;

beforeEach(function (): void {
    config(['whatsapp.partner' => ['access_token' => 'partner-token', 'business_id' => '506914307656634']]);
});

it('makes the partner client from config/whatsapp.php, with the shared app ID and secret', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['access_token' => 'customer-token', 'token_type' => 'bearer'])]);

    expect(WhatsApp::partner())->toBeInstanceOf(PartnerClient::class)
        ->and(WhatsApp::partner())->toBe(WhatsApp::partner())
        ->and(WhatsApp::partner()->businessId())->toBe('506914307656634')
        ->and(WhatsApp::partner()->signup()->exchangeCode('code'))->toBe('customer-token');

    Http::assertSent(static function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return str_starts_with($request->url(), 'https://graph.facebook.com/v27.0/oauth/access_token')
            && $request->header('Authorization') === ['Bearer partner-token']
            && $query === ['client_id' => '1234567890', 'client_secret' => TestCase::APP_SECRET, 'code' => 'code'];
    });
});

it('lets the partner settings override the shared ones', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['data' => []])]);
    config(['whatsapp.partner' => ['access_token' => 'partner-token', 'app_id' => '999', 'api_version' => 'v26.0']]);

    WhatsApp::partner()->solutions()->list();

    Http::assertSent(static fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.facebook.com/v26.0/999/whatsapp_business_solutions'));
});

it('resolves the partner client from the container', function (): void {
    expect(app(PartnerClientContract::class))->toBe(WhatsApp::partner());
});

it('refuses a partner client that is not configured', function (array $partner, string $message): void {
    config(['whatsapp.partner' => $partner]);

    expect(fn (): PartnerClientContract => WhatsApp::partner())->toThrow(InvalidConnection::class, $message);
})->with([
    'no token' => [['access_token' => null], 'partner.access_token'],
    'a blank token' => [['access_token' => '  '], 'The WhatsApp partner client has no access_token'],
    'a bad timeout' => [['access_token' => 'token', 'http' => ['timeout' => 0, 'connect_timeout' => 1]], 'http.timeout must be a number of seconds above 0'],
]);

it('makes the partner client again after a purge', function (): void {
    $partner = WhatsApp::partner();
    WhatsApp::purge();

    expect(WhatsApp::partner())->not->toBe($partner);
});

it('fakes the partner client with the configured IDs', function (): void {
    WhatsApp::fake();

    $partner = WhatsApp::partner();

    expect($partner)->toBeInstanceOf(PartnerClientFake::class)
        ->and($partner->appId())->toBe('1234567890')
        ->and($partner->businessId())->toBe('506914307656634')
        ->and(app(PartnerClientContract::class))->toBe($partner);

    $partner->clientBusinesses()->connect('1', 'Kololo Kitchen');

    expect(WhatsApp::partner()->clientBusinesses()->list()->items)->toHaveCount(1);
});

it('fakes the partner client even when none is configured', function (): void {
    config(['whatsapp.partner' => null, 'whatsapp.app_id' => null]);
    WhatsApp::fake();

    expect(WhatsApp::partner()->appId())->toBe((new PartnerClientFake)->appId());
});

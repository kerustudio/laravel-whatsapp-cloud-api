<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\TestCase;

it('checks each connection with Meta and the webhook setup', function (): void {
    Http::fake([
        'graph.facebook.com/v27.0/106540352242922*' => Http::response([
            'id' => '106540352242922',
            'display_phone_number' => '+1 555-078-3881',
            'verified_name' => 'Kololo Kitchen',
            'quality_rating' => 'GREEN',
        ]),
        'graph.facebook.com/v26.0/106540352242923*' => Http::response([
            'error' => ['message' => 'Invalid OAuth access token.', 'type' => 'OAuthException', 'code' => 190],
        ], 401),
    ]);

    $this->artisan('whatsapp:check')
        ->expectsOutputToContain('Kololo Kitchen · +1 555-078-3881 · quality high')
        ->expectsOutputToContain('Invalid OAuth access token.')
        ->expectsOutputToContain('/whatsapp/webhook')
        ->assertFailed();
});

it('passes when every connection and webhook setting checks out', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '106540352242922', 'verified_name' => 'Kololo Kitchen'])]);

    $this->artisan('whatsapp:check', ['--connection' => ['main']])
        ->expectsOutputToContain('Kololo Kitchen · 106540352242922')
        ->doesntExpectOutputToContain('support')
        ->assertSuccessful();
});

it('fails when a webhook secret is missing', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '106540352242922'])]);
    config(['whatsapp.webhook.app_secret' => null]);

    $this->artisan('whatsapp:check', ['--connection' => ['main']])
        ->expectsOutputToContain('WHATSAPP_APP_SECRET')
        ->assertFailed();
});

it('creates an invokable handler in app/WhatsApp', function (): void {
    $this->artisan('make:whatsapp-handler', ['name' => 'ShowMenu'])->assertSuccessful();

    $path = app_path('WhatsApp/ShowMenu.php');

    expect(File::get($path))
        ->toContain('namespace App\WhatsApp;')
        ->toContain('public function __invoke(TextMessage $message): void');

    exec('php -l '.escapeshellarg($path), $output, $exitCode);
    expect($exitCode)->toBe(0);

    File::deleteDirectory(app_path('WhatsApp'));
});

it('shows a display name in review and where webhooks go', function (): void {
    Http::fake(static function (Request $request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return Http::response(match ($query['fields'] ?? null) {
            'new_display_name,new_name_status' => ['new_display_name' => 'Kololo Kitchen', 'new_name_status' => 'PENDING_REVIEW', 'id' => '106540352242922'],
            'webhook_configuration' => ['webhook_configuration' => ['application' => 'https://example.com/whatsapp/webhook'], 'id' => '106540352242922'],
            default => ['id' => '106540352242922', 'verified_name' => 'Kololo'],
        });
    });
    URL::forceRootUrl('https://example.com');
    URL::forceScheme('https');

    $this->artisan('whatsapp:check', ['--connection' => ['main']])
        ->expectsOutputToContain('Kololo Kitchen · in review')
        ->expectsOutputToContain('https://example.com/whatsapp/webhook')
        ->doesntExpectOutputToContain('not this app')
        ->assertSuccessful();
});

it('warns when webhooks go elsewhere, without failing', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '106540352242922', 'webhook_configuration' => ['application' => 'https://old.example.com/hook']])]);

    $this->artisan('whatsapp:check', ['--connection' => ['main']])
        ->expectsOutputToContain('https://old.example.com/hook, not this app\'s webhook route')
        ->assertSuccessful();
});

it('subscribes each business account with the webhook route as its callback URL', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);
    URL::forceRootUrl('https://example.com');
    URL::forceScheme('https');

    $this->artisan('whatsapp:subscribe', ['--connection' => ['main']])
        ->expectsOutputToContain('https://example.com/whatsapp/webhook')
        ->assertSuccessful();

    Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v27.0/102290129340398/subscribed_apps'
        && $request['override_callback_uri'] === 'https://example.com/whatsapp/webhook'
        && $request['verify_token'] === TestCase::VERIFY_TOKEN);
});

it('sets the callback URL on phone numbers, or a given URL', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);

    $this->artisan('whatsapp:subscribe', ['--connection' => ['support'], '--phone-number' => true, '--url' => 'https://hooks.example.com/whatsapp'])
        ->assertSuccessful();

    Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v26.0/106540352242923'
        && $request['webhook_configuration']['override_callback_uri'] === 'https://hooks.example.com/whatsapp');
});

it('reports connections it could not subscribe', function (): void {
    Http::fake();
    URL::forceRootUrl('https://example.com');
    URL::forceScheme('https');

    $this->artisan('whatsapp:subscribe', ['--connection' => ['support']])
        ->expectsOutputToContain('withBusinessAccountId')
        ->assertFailed();

    $this->artisan('whatsapp:subscribe', ['--url' => 'http://insecure.example.com'])
        ->expectsOutputToContain('https')
        ->assertFailed();

    Http::assertNothingSent();
});

it('needs the verify token to subscribe', function (): void {
    config(['whatsapp.webhook.verify_token' => null]);

    $this->artisan('whatsapp:subscribe')
        ->expectsOutputToContain('WHATSAPP_WEBHOOK_VERIFY_TOKEN')
        ->assertFailed();
});

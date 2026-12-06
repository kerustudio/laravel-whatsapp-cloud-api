<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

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

<?php

declare(strict_types=1);

use Illuminate\Support\ServiceProvider;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\MessagesContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\TemplatesContract;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppManager;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppServiceProvider;
use KeruStudio\WhatsAppCloudApi\Resources\Messages;
use KeruStudio\WhatsAppCloudApi\Resources\Templates;
use KeruStudio\WhatsAppCloudApi\WhatsApp;

it('merges the package config', function (): void {
    expect(config('whatsapp.default'))->toBe('main')
        ->and(config('whatsapp.api_version'))->toBe(WhatsApp::DEFAULT_API_VERSION)
        ->and(config('whatsapp.http'))->toBe(['timeout' => 30.0, 'connect_timeout' => 10.0]);
});

it('publishes the config', function (): void {
    expect(ServiceProvider::pathsToPublish(WhatsAppServiceProvider::class, 'whatsapp-config'))
        ->toContain(config_path('whatsapp.php'));
});

it('shares one manager', function (): void {
    expect(app(WhatsAppManager::class))->toBe(app(WhatsAppManager::class));
});

it('binds the client and each resource to the default connection', function (): void {
    $client = app(ClientContract::class);

    expect($client)->toBe(app(WhatsAppManager::class)->connection())
        ->and(app(MessagesContract::class))->toBeInstanceOf(Messages::class)
        ->and(app(TemplatesContract::class))->toBeInstanceOf(Templates::class);
});

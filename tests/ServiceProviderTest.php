<?php

declare(strict_types=1);

use Illuminate\Support\ServiceProvider;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\MessagesContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\TemplatesContract;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp as WhatsAppFacade;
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

it('binds every resource of the client contract', function (string $method, string $contract): void {
    $whatsapp = WhatsAppFacade::fake();

    expect(app($contract))->toBe($whatsapp->{$method}());
})->with(function (): array {
    $resources = [];

    foreach ((new ReflectionClass(ClientContract::class))->getMethods() as $method) {
        $type = $method->getReturnType();

        if ($type instanceof ReflectionNamedType && str_ends_with($type->getName(), 'Contract')) {
            $resources[$method->getName()] = [$method->getName(), $type->getName()];
        }
    }

    return $resources;
});

it('documents every client method on the facade', function (): void {
    $docComment = (string) (new ReflectionClass(WhatsAppFacade::class))->getDocComment();
    $methods = array_map(static fn (ReflectionMethod $method): string => $method->getName(), (new ReflectionClass(ClientContract::class))->getMethods());

    $undocumented = array_filter($methods, static fn (string $method): bool => preg_match('/@method static \S+ '.$method.'\(/', $docComment) !== 1);

    expect($undocumented)->toBe([]);
});

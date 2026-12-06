<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests;

use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [WhatsAppServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['WhatsApp' => WhatsApp::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('whatsapp.app_id', '1234567890');
        $app['config']->set('whatsapp.connections', [
            'main' => [
                'access_token' => 'main-token',
                'phone_number_id' => '106540352242922',
                'business_account_id' => '102290129340398',
            ],
            'support' => [
                'access_token' => 'support-token',
                'phone_number_id' => '106540352242923',
                'api_version' => 'v26.0',
            ],
        ]);
    }
}

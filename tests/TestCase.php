<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests;

use Illuminate\Routing\Router;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const APP_SECRET = 'test-app-secret';

    public const VERIFY_TOKEN = 'test-verify-token';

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
        $app['config']->set('whatsapp.webhook.verify_token', self::VERIFY_TOKEN);
        $app['config']->set('whatsapp.webhook.app_secret', self::APP_SECRET);
        $app['config']->set('whatsapp.webhook.routes', null);
        $app['config']->set('whatsapp.webhook.queue.connection', 'sync');
        $app['config']->set('cache.default', 'array');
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

    /**
     * @param  Router  $router
     */
    protected function defineRoutes($router): void
    {
        $router->whatsappWebhook();
    }
}

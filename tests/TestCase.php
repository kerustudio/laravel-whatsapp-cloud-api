<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Testing\InteractsWithWhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Flows\BookingFlow;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Flows\BrokenFlow;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppServiceProvider;
use KeruStudio\WhatsAppFlowsCrypto\KeyPair;
use KeruStudio\WhatsAppFlowsCrypto\Laravel\WhatsAppFlowsCryptoServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use InteractsWithWhatsApp;

    public const APP_SECRET = 'test-app-secret';

    public const VERIFY_TOKEN = 'test-verify-token';

    private static ?KeyPair $flowKeys = null;

    public static function flowKeys(): KeyPair
    {
        return self::$flowKeys ??= KeyPair::generate();
    }

    protected function getPackageProviders($app): array
    {
        return [WhatsAppServiceProvider::class, WhatsAppFlowsCryptoServiceProvider::class];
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
        $app['config']->set('whatsapp-flows-crypto.private_key', self::flowKeys()->privateKeyPem);
        $app['config']->set('whatsapp-flows-crypto.app_secret', self::APP_SECRET);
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
        Route::whatsappWebhook();
        Route::whatsappFlow('flows/booking', BookingFlow::class)->name('flows.booking');
        Route::whatsappFlow('flows/broken', BrokenFlow::class);
    }
}

<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Contracts\PartnerClientContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\AnalyticsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\BlockedUsersContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\BusinessAccountContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\BusinessComplianceContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\BusinessProfileContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\BusinessUsernamesContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\CallPermissionsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\CallsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\CallSettingsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\CommerceSettingsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\ContactBookContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\FlowsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\GroupsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\MarketingMessagesContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\MediaContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\MessagesContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\OfficialBusinessAccountContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\PaymentConfigurationsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\PaymentsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\PhoneNumberContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\PhoneNumbersContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\QrCodesContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\TemplateGroupsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\TemplatesContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\UploadsContract;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\WelcomeSequencesContract;
use KeruStudio\WhatsAppCloudApi\Laravel\Console\CheckCommand;
use KeruStudio\WhatsAppCloudApi\Laravel\Console\MakeFlowCommand;
use KeruStudio\WhatsAppCloudApi\Laravel\Console\MakeHandlerCommand;
use KeruStudio\WhatsAppCloudApi\Laravel\Console\SubscribeCommand;
use KeruStudio\WhatsAppCloudApi\Laravel\Conversations\Conversations;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidFlowEndpoint;
use KeruStudio\WhatsAppCloudApi\Laravel\Flows\FlowsCrypto;
use KeruStudio\WhatsAppCloudApi\Laravel\Http\Controllers\FlowEndpointController;
use KeruStudio\WhatsAppCloudApi\Laravel\Http\Controllers\WebhookController;
use KeruStudio\WhatsAppCloudApi\Laravel\Http\Middleware\VerifyWebhookSignature;
use KeruStudio\WhatsAppCloudApi\Laravel\Notifications\WhatsAppChannel;
use KeruStudio\WhatsAppCloudApi\Laravel\Routing\UpdateRoutes;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\WebhookConfig;
use KeruStudio\WhatsAppFlowsCrypto\Laravel\Http\Middleware\HandleFlowRequest;

final class WhatsAppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/whatsapp.php', 'whatsapp');

        $this->app->singleton(WhatsAppManager::class);
        $this->app->singleton(Conversations::class);
        $this->app->singleton(WebhookConfig::class);
        $this->app->singleton(UpdateRoutes::class);

        $this->app->bind(ClientContract::class, static fn (Application $app): ClientContract => $app->make(WhatsAppManager::class)->current());

        $this->app->bind(PartnerClientContract::class, static fn (Application $app): PartnerClientContract => $app->make(WhatsAppManager::class)->partner());

        foreach ($this->resources() as $contract => $resource) {
            $this->app->bind($contract, static fn (Application $app): object => $resource($app->make(ClientContract::class)));
        }
    }

    public function boot(): void
    {
        Router::macro('whatsappWebhook', function (string $uri = 'whatsapp/webhook'): void {
            /** @var Router $this */
            $this->get($uri, [WebhookController::class, 'verify'])->name('whatsapp.webhook.verify');

            $this->post($uri, [WebhookController::class, 'receive'])
                ->middleware(VerifyWebhookSignature::class)
                ->withoutMiddleware([ValidateCsrfToken::class, VerifyCsrfToken::class])
                ->name('whatsapp.webhook');
        });

        Router::macro('whatsappFlow', function (string $uri, string $endpoint): Route {
            /** @var Router $this */
            Container::getInstance()->make(FlowsCrypto::class)->ensureInstalled();

            if (! class_exists($endpoint)) {
                throw InvalidFlowEndpoint::undefined($endpoint);
            }

            return $this->post($uri, FlowEndpointController::class)
                ->middleware(HandleFlowRequest::class)
                ->withoutMiddleware([ValidateCsrfToken::class, VerifyCsrfToken::class])
                ->defaults(FlowEndpointController::ENDPOINT, $endpoint);
        });

        $this->callAfterResolving(ChannelManager::class, static function (ChannelManager $channels): void {
            $channels->extend(WhatsAppChannel::NAME, fn (Application $app): WhatsAppChannel => $app->make(WhatsAppChannel::class));
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/whatsapp.php' => $this->app->configPath('whatsapp.php'),
            ], 'whatsapp-config');

            $this->publishes([
                __DIR__.'/../stubs/whatsapp.php' => $this->app->basePath('routes/whatsapp.php'),
            ], 'whatsapp-routes');

            $this->commands([CheckCommand::class, MakeFlowCommand::class, MakeHandlerCommand::class, SubscribeCommand::class]);
        }
    }

    /**
     * Each resource contract, resolved from the default connection.
     *
     * @return array<class-string, Closure(ClientContract): object>
     */
    private function resources(): array
    {
        return [
            MessagesContract::class => static fn (ClientContract $whatsapp): MessagesContract => $whatsapp->messages(),
            MediaContract::class => static fn (ClientContract $whatsapp): MediaContract => $whatsapp->media(),
            GroupsContract::class => static fn (ClientContract $whatsapp): GroupsContract => $whatsapp->groups(),
            BlockedUsersContract::class => static fn (ClientContract $whatsapp): BlockedUsersContract => $whatsapp->blockedUsers(),
            BusinessUsernamesContract::class => static fn (ClientContract $whatsapp): BusinessUsernamesContract => $whatsapp->username(),
            ContactBookContract::class => static fn (ClientContract $whatsapp): ContactBookContract => $whatsapp->contactBook(),
            TemplatesContract::class => static fn (ClientContract $whatsapp): TemplatesContract => $whatsapp->templates(),
            TemplateGroupsContract::class => static fn (ClientContract $whatsapp): TemplateGroupsContract => $whatsapp->templateGroups(),
            UploadsContract::class => static fn (ClientContract $whatsapp): UploadsContract => $whatsapp->uploads(),
            FlowsContract::class => static fn (ClientContract $whatsapp): FlowsContract => $whatsapp->flows(),
            PhoneNumberContract::class => static fn (ClientContract $whatsapp): PhoneNumberContract => $whatsapp->phoneNumber(),
            BusinessProfileContract::class => static fn (ClientContract $whatsapp): BusinessProfileContract => $whatsapp->businessProfile(),
            CommerceSettingsContract::class => static fn (ClientContract $whatsapp): CommerceSettingsContract => $whatsapp->commerceSettings(),
            CallPermissionsContract::class => static fn (ClientContract $whatsapp): CallPermissionsContract => $whatsapp->callPermissions(),
            CallsContract::class => static fn (ClientContract $whatsapp): CallsContract => $whatsapp->calls(),
            CallSettingsContract::class => static fn (ClientContract $whatsapp): CallSettingsContract => $whatsapp->callSettings(),
            PaymentsContract::class => static fn (ClientContract $whatsapp): PaymentsContract => $whatsapp->payments(),
            PaymentConfigurationsContract::class => static fn (ClientContract $whatsapp): PaymentConfigurationsContract => $whatsapp->paymentConfigurations(),
            PhoneNumbersContract::class => static fn (ClientContract $whatsapp): PhoneNumbersContract => $whatsapp->phoneNumbers(),
            AnalyticsContract::class => static fn (ClientContract $whatsapp): AnalyticsContract => $whatsapp->analytics(),
            MarketingMessagesContract::class => static fn (ClientContract $whatsapp): MarketingMessagesContract => $whatsapp->marketingMessages(),
            QrCodesContract::class => static fn (ClientContract $whatsapp): QrCodesContract => $whatsapp->qrCodes(),
            OfficialBusinessAccountContract::class => static fn (ClientContract $whatsapp): OfficialBusinessAccountContract => $whatsapp->officialBusinessAccount(),
            BusinessComplianceContract::class => static fn (ClientContract $whatsapp): BusinessComplianceContract => $whatsapp->complianceInfo(),
            BusinessAccountContract::class => static fn (ClientContract $whatsapp): BusinessAccountContract => $whatsapp->businessAccount(),
            WelcomeSequencesContract::class => static fn (ClientContract $whatsapp): WelcomeSequencesContract => $whatsapp->welcomeSequences(),
        ];
    }
}

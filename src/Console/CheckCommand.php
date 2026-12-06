<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\WebhookConfig;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppManager;
use KeruStudio\WhatsAppCloudApi\Responses\PhoneNumbers\PhoneNumberInfo;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'whatsapp:check', description: 'Check each WhatsApp connection with Meta, and the webhook setup')]
final class CheckCommand extends Command
{
    protected $signature = 'whatsapp:check
        {--connection=* : Only check these connections}';

    private bool $failed = false;

    public function handle(WhatsAppManager $whatsapp, WebhookConfig $webhook, Router $router): int
    {
        $this->newLine();
        $this->components->twoColumnDetail('<fg=green;options=bold>Connections</>');

        foreach ($this->connections($whatsapp) as $name) {
            $this->checkConnection($whatsapp, $name);
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=green;options=bold>Webhook</>');
        $this->checkWebhook($webhook, $router);
        $this->newLine();

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function connections(WhatsAppManager $whatsapp): array
    {
        $only = array_values(array_filter(Arr::wrap($this->option('connection')), is_string(...)));

        return $only === [] ? $whatsapp->connectionNames() : $only;
    }

    private function checkConnection(WhatsAppManager $whatsapp, string $name): void
    {
        try {
            $this->components->twoColumnDetail($name, $this->describe($whatsapp->connection($name)->phoneNumber()->retrieve()));
        } catch (WhatsAppException $exception) {
            $this->failCheck($name, $exception->getMessage());
        }
    }

    private function describe(PhoneNumberInfo $number): string
    {
        $quality = match ($number->qualityValue) {
            'GREEN' => '<fg=green>quality high</>',
            'YELLOW' => '<fg=yellow>quality medium</>',
            'RED' => '<fg=red>quality low</>',
            null => null,
            default => 'quality '.strtolower($number->qualityValue),
        };

        return implode(' · ', array_filter([$number->verifiedName, $number->displayPhoneNumber ?? $number->id, $quality], static fn (?string $part): bool => $part !== null && $part !== ''));
    }

    private function checkWebhook(WebhookConfig $webhook, Router $router): void
    {
        $route = $router->getRoutes()->getByName('whatsapp.webhook');

        if ($route === null) {
            $this->components->twoColumnDetail('Route', '<fg=yellow>not registered: add Route::whatsappWebhook()</>');

            return;
        }

        $this->components->twoColumnDetail('Route', '/'.ltrim($route->uri(), '/'));

        foreach (['Verify token' => $webhook->verifyToken(...), 'App secret' => $webhook->appSecrets(...)] as $setting => $read) {
            try {
                $read();
                $this->components->twoColumnDetail($setting, '<fg=green>set</>');
            } catch (WhatsAppException $exception) {
                $this->failCheck($setting, $exception->getMessage());
            }
        }
    }

    private function failCheck(string $first, string $reason): void
    {
        $this->failed = true;
        $this->components->twoColumnDetail($first, '<fg=red>'.$reason.'</>');
    }
}

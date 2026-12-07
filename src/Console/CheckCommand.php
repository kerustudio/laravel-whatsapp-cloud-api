<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Console;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Routing\Router;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;
use KeruStudio\WhatsAppCloudApi\Laravel\Console\Concerns\SelectsConnections;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\WebhookConfig;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppManager;
use KeruStudio\WhatsAppCloudApi\PhoneNumbers\NameStatus;
use KeruStudio\WhatsAppCloudApi\Responses\PhoneNumbers\DisplayNameRequest;
use KeruStudio\WhatsAppCloudApi\Responses\PhoneNumbers\PhoneNumberInfo;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'whatsapp:check', description: 'Check each WhatsApp connection with Meta, and the webhook setup')]
final class CheckCommand extends Command
{
    use SelectsConnections;

    protected $signature = 'whatsapp:check
        {--connection=* : Only check these connections}';

    private bool $failed = false;

    public function handle(WhatsAppManager $whatsapp, WebhookConfig $webhook, Router $router): int
    {
        $this->newLine();
        $this->components->twoColumnDetail('<fg=green;options=bold>Connections</>');

        foreach ($this->connections($whatsapp) as $name) {
            $this->checkConnection($whatsapp, $name, $this->webhookUrl($router));
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=green;options=bold>Webhook</>');
        $this->checkWebhook($webhook, $router);
        $this->newLine();

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    private function checkConnection(WhatsAppManager $whatsapp, string $name, ?string $webhookUrl): void
    {
        try {
            $phoneNumber = $whatsapp->connection($name)->phoneNumber();
            $this->components->twoColumnDetail($name, $this->describe($phoneNumber->retrieve()));
        } catch (WhatsAppException $exception) {
            $this->failCheck($name, $exception->getMessage());

            return;
        }

        $this->warnOnFailure('  Display name', fn (): ?string => $this->describeDisplayName($phoneNumber->displayNameRequest()));
        $this->warnOnFailure('  Webhooks', fn (): string => $this->describeWebhook($phoneNumber->webhookConfiguration()->effectiveUrl(), $webhookUrl));
    }

    /**
     * Shows what the check reads, or its error as a warning: these settings don't stop the
     * connection from working.
     *
     * @param  Closure(): ?string  $read
     */
    private function warnOnFailure(string $first, Closure $read): void
    {
        try {
            $detail = $read();
        } catch (WhatsAppException $exception) {
            $detail = '<fg=yellow>'.$exception->getMessage().'</>';
        }

        if ($detail !== null) {
            $this->components->twoColumnDetail($first, $detail);
        }
    }

    private function describeDisplayName(DisplayNameRequest $request): ?string
    {
        if ($request->name === null) {
            return null;
        }

        return $request->name.' · '.match ($request->status()) {
            NameStatus::PendingReview => '<fg=yellow>in review</>',
            NameStatus::Approved, NameStatus::AvailableWithoutReview => '<fg=green>approved, applies when the number registers again</>',
            NameStatus::Declined => '<fg=red>declined</>',
            NameStatus::Expired => '<fg=red>expired</>',
            NameStatus::None, null => strtolower($request->statusValue ?? 'no status'),
        };
    }

    private function describeWebhook(?string $callbackUrl, ?string $webhookUrl): string
    {
        return match (true) {
            $callbackUrl === null => '<fg=yellow>no callback URL: run whatsapp:subscribe</>',
            $callbackUrl === $webhookUrl => '<fg=green>'.$callbackUrl.'</>',
            default => '<fg=yellow>'.$callbackUrl.', not this app\'s webhook route</>',
        };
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

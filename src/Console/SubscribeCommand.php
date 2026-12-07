<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Routing\Router;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;
use KeruStudio\WhatsAppCloudApi\Laravel\Console\Concerns\SelectsConnections;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\WebhookConfig;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppManager;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Subscribes the app to each connection's business account, with the webhook route as the
 * account's callback URL, or the number's alone with `--phone-number`. Meta checks the URL
 * with the verify token at once, so the route must be reachable over HTTPS.
 */
#[AsCommand(name: 'whatsapp:subscribe', description: 'Point Meta\'s webhooks for each WhatsApp connection at this app')]
final class SubscribeCommand extends Command
{
    use SelectsConnections;

    protected $signature = 'whatsapp:subscribe
        {--connection=* : Only subscribe these connections}
        {--url= : The callback URL, instead of the webhook route\'s}
        {--phone-number : Set the URL on each phone number instead of its business account}';

    public function handle(WhatsAppManager $whatsapp, WebhookConfig $webhook, Router $router): int
    {
        $url = $this->option('url');
        $url = is_string($url) && $url !== '' ? $url : $this->webhookUrl($router);

        if ($url === null) {
            $this->components->error('The webhook route is not registered. Add Route::whatsappWebhook(), or pass --url.');

            return self::FAILURE;
        }

        try {
            $verifyToken = $webhook->verifyToken();
        } catch (WhatsAppException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $failed = false;

        foreach ($this->connections($whatsapp) as $name) {
            try {
                $client = $whatsapp->connection($name);

                if ($this->option('phone-number') === true) {
                    $client->phoneNumber()->overrideWebhook($url, $verifyToken);
                } else {
                    $client->businessAccount()->subscriptions()->overrideWebhook($url, $verifyToken);
                }

                $this->components->twoColumnDetail($name, '<fg=green>'.$url.'</>');
            } catch (WhatsAppException $exception) {
                $failed = true;
                $this->components->twoColumnDetail($name, '<fg=red>'.$exception->getMessage().'</>');
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

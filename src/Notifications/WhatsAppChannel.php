<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Notifications;

use Illuminate\Notifications\Notification;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Exceptions\OutsideCustomerServiceWindow;
use KeruStudio\WhatsAppCloudApi\Identity\Bsuid;
use KeruStudio\WhatsAppCloudApi\Identity\Group;
use KeruStudio\WhatsAppCloudApi\Identity\Recipient;
use KeruStudio\WhatsAppCloudApi\Identity\User;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidNotification;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppManager;
use KeruStudio\WhatsAppCloudApi\Messages\Message;
use KeruStudio\WhatsAppCloudApi\Messages\Template;
use KeruStudio\WhatsAppCloudApi\Responses\Messages\SendResponse;

/**
 * Sends notifications as WhatsApp messages.
 *
 * The notification's `toWhatsApp($notifiable)` returns any message, such as
 * `Text::make()->body(...)`, and the notifiable's `routeNotificationForWhatsApp()` gives the
 * recipient, unless the message names one already. Notifiables without a route are skipped.
 *
 * Messages go out from the current client: the default connection, or the number an update
 * came to while it is handled. `whatsAppConnection($notifiable)` on the notification may
 * name another connection or return a client, such as a tenant's.
 *
 * When Meta refuses a message because the user last wrote more than 24 hours ago, the
 * template from `toWhatsAppTemplate($notifiable)` is sent instead, if the notification has
 * one. Returning null there lets the error through.
 *
 * A notification whose `whatsAppMarketing($notifiable)` returns true goes through the
 * Marketing Messages API, which takes only marketing templates.
 */
final readonly class WhatsAppChannel
{
    public const NAME = 'whatsapp';

    public function __construct(private WhatsAppManager $whatsapp) {}

    public function send(object $notifiable, Notification $notification): ?SendResponse
    {
        if (! method_exists($notification, 'toWhatsApp')) {
            throw InvalidNotification::missingMethod($notification, 'toWhatsApp');
        }

        $message = $this->checked($notification, 'toWhatsApp', $notification->toWhatsApp($notifiable));
        $recipient = $message->recipient() ?? $this->route($notifiable, $notification);

        if ($recipient === null) {
            return null;
        }

        $client = $this->client($notifiable, $notification);

        if ($this->isMarketing($notifiable, $notification)) {
            if (! $message instanceof Template) {
                throw InvalidNotification::marketingNeedsTemplate($notification, $message);
            }

            return $client->marketingMessages()->send($message->withRecipient($recipient));
        }

        try {
            return $client->messages()->send($message->withRecipient($recipient));
        } catch (OutsideCustomerServiceWindow $exception) {
            if (! method_exists($notification, 'toWhatsAppTemplate')) {
                throw $exception;
            }

            $template = $notification->toWhatsAppTemplate($notifiable);

            if ($template === null) {
                throw $exception;
            }

            $template = $this->checked($notification, 'toWhatsAppTemplate', $template);

            return $client->messages()->send($template->withRecipient($recipient));
        }
    }

    private function checked(Notification $notification, string $method, mixed $message): Message
    {
        return $message instanceof Message ? $message : throw InvalidNotification::notAMessage($notification, $method, $message);
    }

    private function route(object $notifiable, Notification $notification): Recipient|User|Group|Bsuid|string|null
    {
        if (! method_exists($notifiable, 'routeNotificationFor')) {
            return null;
        }

        $route = $notifiable->routeNotificationFor(self::NAME, $notification);

        return match (true) {
            $route === null, $route === '' => null,
            $route instanceof Recipient, $route instanceof User, $route instanceof Group, $route instanceof Bsuid, is_string($route) => $route,
            default => throw InvalidNotification::invalidRoute($notifiable, $route),
        };
    }

    private function isMarketing(object $notifiable, Notification $notification): bool
    {
        return method_exists($notification, 'whatsAppMarketing') && $notification->whatsAppMarketing($notifiable) === true;
    }

    private function client(object $notifiable, Notification $notification): ClientContract
    {
        $connection = method_exists($notification, 'whatsAppConnection') ? $notification->whatsAppConnection($notifiable) : null;

        return match (true) {
            $connection === null => $this->whatsapp->current(),
            is_string($connection) => $this->whatsapp->connection($connection),
            $connection instanceof ClientContract => $connection,
            default => throw InvalidNotification::invalidConnection($notification, $connection),
        };
    }
}

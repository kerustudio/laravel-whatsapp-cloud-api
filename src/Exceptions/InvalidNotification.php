<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Exceptions;

use InvalidArgumentException;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;

/**
 * A notification sent through the WhatsApp channel that can't be turned into a message.
 */
final class InvalidNotification extends InvalidArgumentException implements WhatsAppException
{
    public static function missingMethod(object $notification, string $method): self
    {
        return new self(sprintf('%s is sent through WhatsApp, so it needs a %s() method returning a message.', $notification::class, $method));
    }

    public static function notAMessage(object $notification, string $method, mixed $value): self
    {
        return new self(sprintf('%s::%s() must return a message, such as Text::make(), not %s.', $notification::class, $method, get_debug_type($value)));
    }

    public static function invalidRoute(object $notifiable, mixed $route): self
    {
        return new self(sprintf('%s::routeNotificationForWhatsApp() must return a phone number, User, Bsuid, Group or Recipient, not %s.', $notifiable::class, get_debug_type($route)));
    }

    public static function invalidConnection(object $notification, mixed $connection): self
    {
        return new self(sprintf('%s::whatsAppConnection() must return a connection name or a client, not %s.', $notification::class, get_debug_type($connection)));
    }
}

<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Exceptions;

use InvalidArgumentException;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;

/**
 * A webhook setting in config/whatsapp.php that is missing or can't be used.
 */
final class InvalidWebhookConfiguration extends InvalidArgumentException implements WhatsAppException
{
    public static function missing(string $setting, string $variable): self
    {
        return new self("The WhatsApp webhook needs whatsapp.webhook.{$setting}: set {$variable} in your .env file.");
    }

    public static function invalid(string $setting, string $expected): self
    {
        return new self("The WhatsApp webhook's whatsapp.webhook.{$setting} must be {$expected}.");
    }
}

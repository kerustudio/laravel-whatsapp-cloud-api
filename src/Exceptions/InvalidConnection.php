<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Exceptions;

use InvalidArgumentException;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;

/**
 * A WhatsApp connection or partner client that isn't configured, or whose settings can't be
 * used.
 */
final class InvalidConnection extends InvalidArgumentException implements WhatsAppException
{
    public static function undefined(string $name): self
    {
        return new self("The WhatsApp connection [{$name}] is not defined in config/whatsapp.php.");
    }

    public static function invalidDefault(): self
    {
        return new self('The default WhatsApp connection in config/whatsapp.php must be the name of a connection.');
    }

    public static function missing(string $subject, string $setting): self
    {
        return new self("{$subject} has no {$setting}.");
    }

    public static function invalid(string $subject, string $setting, string $expected): self
    {
        return new self("{$subject}'s {$setting} must be {$expected}.");
    }

    public static function partnerNotConfigured(): self
    {
        return new self('The WhatsApp partner client is not configured. Set partner.access_token in config/whatsapp.php.');
    }
}

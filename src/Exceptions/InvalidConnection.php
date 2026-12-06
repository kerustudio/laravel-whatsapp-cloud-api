<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Exceptions;

use InvalidArgumentException;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;

/**
 * A WhatsApp connection that isn't configured, or whose settings can't be used.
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

    public static function missing(?string $name, string $setting): self
    {
        return new self(self::describe($name)." has no {$setting}.");
    }

    public static function invalid(?string $name, string $setting, string $expected): self
    {
        return new self(self::describe($name)."'s {$setting} must be {$expected}.");
    }

    private static function describe(?string $name): string
    {
        return $name === null ? 'The WhatsApp connection built with WhatsApp::build()' : "The WhatsApp connection [{$name}]";
    }
}

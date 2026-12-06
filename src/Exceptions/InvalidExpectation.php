<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Exceptions;

use InvalidArgumentException;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;

/**
 * A reply expected with a handler or wait that can't be kept until the reply comes.
 */
final class InvalidExpectation extends InvalidArgumentException implements WhatsAppException
{
    public static function undefinedHandler(string $handler): self
    {
        return new self("The handler [{$handler}] for the expected reply doesn't exist.");
    }

    public static function notAMessageClass(string $class): self
    {
        return new self("Replies can only be expected as incoming message classes, such as TextMessage::class, not [{$class}].");
    }

    public static function notInTheFuture(): self
    {
        return new self('A reply must be expected for some time from now.');
    }
}

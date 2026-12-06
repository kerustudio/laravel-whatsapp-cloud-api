<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Exceptions;

use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;
use LogicException;

/**
 * Flow endpoints were asked for without the package that encrypts them.
 */
final class FlowsCryptoMissing extends LogicException implements WhatsAppException
{
    public static function forEndpoints(): self
    {
        return new self('Flow endpoints are encrypted by kerustudio/laravel-whatsapp-flows-crypto. Install it with: composer require kerustudio/laravel-whatsapp-flows-crypto');
    }
}

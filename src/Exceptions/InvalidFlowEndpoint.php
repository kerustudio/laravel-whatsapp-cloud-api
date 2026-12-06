<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Exceptions;

use InvalidArgumentException;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;

/**
 * A flow endpoint class that can't answer the request WhatsApp sent.
 */
final class InvalidFlowEndpoint extends InvalidArgumentException implements WhatsAppException
{
    public static function undefined(string $class): self
    {
        return new self("The flow endpoint [{$class}] doesn't exist.");
    }

    public static function missingMethod(string $class, string $method, string $action): self
    {
        return new self("The flow endpoint [{$class}] received a {$action} request, so it needs a {$method}() method returning a FlowResponse.");
    }

    public static function notAResponse(string $class, string $method, mixed $response): self
    {
        return new self(sprintf('%s::%s() must return a FlowResponse, such as FlowResponse::screen(), not %s.', $class, $method, get_debug_type($response)));
    }
}

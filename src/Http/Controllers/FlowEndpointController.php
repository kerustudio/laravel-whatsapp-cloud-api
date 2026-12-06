<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Http\Controllers;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidFlowEndpoint;
use KeruStudio\WhatsAppFlowsCrypto\DecryptedRequest;
use KeruStudio\WhatsAppFlowsCrypto\Enums\Action;
use KeruStudio\WhatsAppFlowsCrypto\Laravel\Http\FlowResponse;
use LogicException;

/**
 * Answers a flow's encrypted endpoint requests with the flow class the route names. The
 * flows crypto middleware has already checked, decrypted and answered pings and error
 * notifications; this calls the class's `init()`, `dataExchange()` or `back()`.
 *
 * Those methods are called through the container and may ask for the `DecryptedRequest`,
 * `string $screen`, `array $data`, `?string $flowToken` and any service.
 */
final readonly class FlowEndpointController
{
    public const ENDPOINT = 'whatsappFlowEndpoint';

    public function __construct(private Container $container) {}

    public function __invoke(Request $request): FlowResponse
    {
        $class = $request->route(self::ENDPOINT);
        $flow = $request->attributes->get(DecryptedRequest::class);

        if (! is_string($class) || ! class_exists($class)) {
            throw InvalidFlowEndpoint::undefined(is_string($class) ? $class : get_debug_type($class));
        }

        if (! $flow instanceof DecryptedRequest) {
            throw new LogicException('Flow endpoint routes must go through the whatsapp-flows middleware.');
        }

        $method = match ($flow->action) {
            Action::Init => 'init',
            Action::DataExchange => 'dataExchange',
            Action::Back => 'back',
            Action::Ping => throw new LogicException('Pings are answered by the whatsapp-flows middleware.'),
        };

        if (! method_exists($class, $method)) {
            throw InvalidFlowEndpoint::missingMethod($class, $method, $flow->action->value);
        }

        $response = $this->container->call("{$class}@{$method}", [
            DecryptedRequest::class => $flow,
            'screen' => $flow->screen,
            'data' => $flow->data,
            'flowToken' => $flow->flowToken,
        ]);

        return $response instanceof FlowResponse ? $response : throw InvalidFlowEndpoint::notAResponse($class, $method, $response);
    }
}

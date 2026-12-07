<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Handlers;

use KeruStudio\WhatsAppCloudApi\Contracts\Resources\CallsContract;
use KeruStudio\WhatsAppCloudApi\Webhooks\Calls\CallConnected;

final class DeclineCalls
{
    public function __invoke(CallConnected $call, CallsContract $calls): void
    {
        $calls->reject($call->id);
    }
}

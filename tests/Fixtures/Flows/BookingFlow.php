<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Flows;

use Illuminate\Contracts\Config\Repository;
use KeruStudio\WhatsAppFlowsCrypto\DecryptedRequest;
use KeruStudio\WhatsAppFlowsCrypto\Exceptions\FlowTokenExpired;
use KeruStudio\WhatsAppFlowsCrypto\Laravel\Http\FlowResponse;

final readonly class BookingFlow
{
    public function __construct(private Repository $config) {}

    public function init(DecryptedRequest $flow): FlowResponse
    {
        if ($flow->flowToken === 'expired') {
            throw new FlowTokenExpired($flow, 'This booking link has expired.');
        }

        return FlowResponse::screen('BOOKING', [
            'branch' => $this->config->get('app.name'),
            'flow_token' => $flow->flowToken,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function dataExchange(string $screen, array $data, ?string $flowToken): FlowResponse
    {
        if ($screen === 'CONFIRM') {
            return FlowResponse::close(['booking' => 'B-1']);
        }

        return FlowResponse::screen('CONFIRM', ['time' => $data['time'] ?? null, 'flow_token' => $flowToken]);
    }
}

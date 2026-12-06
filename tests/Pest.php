<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\TestCase;
use KeruStudio\WhatsAppFlowsCrypto\Laravel\Testing\InteractsWithWhatsAppFlows;

uses(TestCase::class, InteractsWithWhatsAppFlows::class)->in(__DIR__);

/**
 * Answers every Graph API call the way Meta answers a sent message.
 */
function metaAcceptsMessages(): void
{
    Http::fake(['graph.facebook.com/*' => Http::response([
        'messaging_product' => 'whatsapp',
        'contacts' => [['input' => '+16505551234', 'wa_id' => '16505551234']],
        'messages' => [['id' => 'wamid.HBgLMTY1MDM4Nzk0MzkVAgARGBJDQjZCMzlEQUE4OTJBMTE4RTUA']],
    ])]);
}

function webhookFixture(string $name, ?string $phoneNumberId = null): string
{
    $payload = (string) file_get_contents(__DIR__."/Fixtures/webhooks/{$name}.json");

    if ($phoneNumberId === null) {
        return $payload;
    }

    $data = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    $data['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] = $phoneNumberId;

    return json_encode($data, JSON_THROW_ON_ERROR);
}

/**
 * Posts the payload to the webhook as Meta does, signed with the app secret.
 */
function postWebhook(string $payload, ?string $secret = TestCase::APP_SECRET): TestResponse
{
    $headers = ['CONTENT_TYPE' => 'application/json'];

    if ($secret !== null) {
        $headers['HTTP_X_HUB_SIGNATURE_256'] = 'sha256='.hash_hmac('sha256', $payload, $secret);
    }

    return test()->call('POST', '/whatsapp/webhook', server: $headers, content: $payload);
}

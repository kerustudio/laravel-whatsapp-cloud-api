<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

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

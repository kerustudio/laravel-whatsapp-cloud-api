<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Testing;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use KeruStudio\WhatsAppCloudApi\Identity\Bsuid;
use KeruStudio\WhatsAppCloudApi\Identity\Group;
use KeruStudio\WhatsAppCloudApi\Identity\User;

/**
 * Webhook payloads shaped as Meta sends them, for tests.
 */
final class WebhookPayload
{
    public const SENDER = '+16505551234';

    /**
     * A notification with one incoming message.
     *
     * @param  string|array<string, mixed>  $message  A text body, or a message object as in Meta's webhook, such as
     *                                                `['type' => 'image', 'image' => ['id' => '...', 'mime_type' => 'image/jpeg']]`.
     * @param  User|string  $from  The sender's phone number, or a user with a phone number, BSUID or both.
     * @param  string  $to  The business phone number ID the message came to.
     * @return array<string, mixed>
     */
    public static function message(string|array $message, User|string $from, string $to, Group|string|null $group = null): array
    {
        $from = is_string($from) ? User::withPhone($from) : $from;
        $message = is_string($message) ? ['type' => 'text', 'text' => ['body' => $message]] : $message;
        $phone = $from->phone === null ? null : ltrim($from->phone, '+');
        $userId = $from->userId instanceof Bsuid ? $from->userId->value : null;
        $parentUserId = $from->parentUserId instanceof Bsuid ? $from->parentUserId->value : null;

        $contact = array_filter([
            'profile' => $from->name === null ? null : ['name' => $from->name],
            'wa_id' => $phone,
            'user_id' => $userId,
            'parent_user_id' => $parentUserId,
        ], static fn (mixed $value): bool => $value !== null);

        $envelope = array_filter([
            'from' => $phone,
            'from_user_id' => $userId,
            'from_parent_user_id' => $parentUserId,
            'group_id' => $group === null ? null : (string) $group,
            'id' => 'wamid.'.Str::random(32),
            'timestamp' => (string) Carbon::now()->getTimestamp(),
        ], static fn (mixed $value): bool => $value !== null);

        return self::notification($to, [
            'contacts' => [$contact],
            'messages' => [[...$envelope, ...$message]],
        ]);
    }

    /**
     * A notification with one change in the `messages` field, such as statuses.
     *
     * @param  array<string, mixed>  $value  The change's value, without `messaging_product` and `metadata`.
     * @return array<string, mixed>
     */
    public static function notification(string $to, array $value): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '0',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => ['display_phone_number' => '', 'phone_number_id' => $to],
                        ...$value,
                    ],
                ]],
            ]],
        ];
    }
}

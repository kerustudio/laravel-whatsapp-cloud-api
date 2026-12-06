<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Conversations;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\InteractsWithTime;
use KeruStudio\WhatsAppCloudApi\Identity\Bsuid;
use KeruStudio\WhatsAppCloudApi\Identity\Group;
use KeruStudio\WhatsAppCloudApi\Identity\User;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\WebhookConfig;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\IncomingMessage;

/**
 * Remembers which handler a user's next message goes to, in the webhook cache store.
 *
 * A conversation is one user in one chat with one business number: the same user in a group
 * and in a direct chat, or writing to two of your numbers, has separate conversations. While
 * Meta moves to BSUIDs a user may arrive with a phone number, a BSUID or both, so each
 * expectation is kept under every identifier the user has and found by any of them.
 */
final readonly class Conversations
{
    use InteractsWithTime;

    public function __construct(
        private CacheFactory $cache,
        private WebhookConfig $config,
    ) {}

    public function put(string $phoneNumberId, IncomingMessage $message, Expectation $expectation): void
    {
        $seconds = $expectation->secondsLeft($this->currentTime());

        if ($seconds === 0) {
            return;
        }

        foreach ($this->keys($phoneNumberId, $message) as $key) {
            $this->store()->put($key, $expectation->toStored(), $seconds);
        }
    }

    public function find(string $phoneNumberId, IncomingMessage $message): ?Expectation
    {
        foreach ($this->keys($phoneNumberId, $message) as $key) {
            $stored = $this->store()->get($key);
            $expectation = is_array($stored) ? Expectation::fromStored($stored) : null;

            if ($expectation instanceof Expectation && $expectation->secondsLeft($this->currentTime()) > 0) {
                return $expectation;
            }
        }

        return null;
    }

    public function forget(string $phoneNumberId, IncomingMessage $message): void
    {
        foreach ($this->keys($phoneNumberId, $message) as $key) {
            $this->store()->forget($key);
        }
    }

    private function store(): Repository
    {
        return $this->cache->store($this->config->cacheStore());
    }

    /**
     * @return list<string>
     */
    private function keys(string $phoneNumberId, IncomingMessage $message): array
    {
        $chat = $message->group instanceof Group ? 'group:'.$message->group->id : 'direct';
        $prefix = "whatsapp:conversation:{$phoneNumberId}:{$chat}:";

        return array_map(static fn (string $identifier): string => $prefix.$identifier, $this->identifiers($message->from));
    }

    /**
     * @return list<string>
     */
    private function identifiers(?User $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        return array_values(array_filter([
            $user->userId instanceof Bsuid ? 'user:'.$user->userId->value : null,
            $user->parentUserId instanceof Bsuid ? 'parent:'.$user->parentUserId->value : null,
            $user->phone === null ? null : 'phone:'.$user->phone,
        ]));
    }
}

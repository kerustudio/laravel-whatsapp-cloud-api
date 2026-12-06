<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Conversations;

use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\IncomingMessage;

/**
 * The handler a user's next message goes to, with the data it was given and the message
 * types it waits for.
 *
 * @phpstan-type Stored array{handler: string, with: array<string, mixed>, only: list<class-string<IncomingMessage>>, expires_at: int}
 */
final readonly class Expectation
{
    /**
     * @param  string  $handler  An invokable class, or `Class@method`.
     * @param  array<string, mixed>  $with
     * @param  list<class-string<IncomingMessage>>  $only
     */
    public function __construct(
        public string $handler,
        public array $with,
        public array $only,
        public int $expiresAt,
    ) {}

    /**
     * @param  array<array-key, mixed>  $stored
     */
    public static function fromStored(array $stored): ?self
    {
        $handler = $stored['handler'] ?? null;
        $with = $stored['with'] ?? null;
        $only = $stored['only'] ?? null;
        $expiresAt = $stored['expires_at'] ?? null;

        if (! is_string($handler) || ! is_array($with) || ! is_array($only) || ! is_int($expiresAt)) {
            return null;
        }

        /** @var array<string, mixed> $with */
        /** @var list<class-string<IncomingMessage>> $only */
        return new self($handler, $with, $only, $expiresAt);
    }

    /**
     * Whether the message is one the handler waits for.
     */
    public function accepts(IncomingMessage $message): bool
    {
        if ($this->only === []) {
            return true;
        }

        foreach ($this->only as $class) {
            if ($message instanceof $class) {
                return true;
            }
        }

        return false;
    }

    public function secondsLeft(int $now): int
    {
        return max(0, $this->expiresAt - $now);
    }

    /**
     * @return Stored
     */
    public function toStored(): array
    {
        return [
            'handler' => $this->handler,
            'with' => $this->with,
            'only' => $this->only,
            'expires_at' => $this->expiresAt,
        ];
    }
}

<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Webhooks;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use KeruStudio\WhatsAppCloudApi\Webhooks\Update;

/**
 * Remembers the updates already received, since Meta may send one more than once.
 */
final readonly class ReceivedUpdates
{
    public function __construct(
        private CacheFactory $cache,
        private WebhookConfig $config,
    ) {}

    /**
     * Records the update and says whether it is new: false when Meta sent it before. The
     * check and the record are one atomic step, so two deliveries can't both claim it.
     */
    public function claim(Update $update): bool
    {
        return $this->store()->add($this->key($update), true, $this->config->cacheSeconds());
    }

    /**
     * Forgets the update, so Meta's next delivery of it is handled.
     */
    public function release(Update $update): void
    {
        $this->store()->forget($this->key($update));
    }

    private function store(): Repository
    {
        return $this->cache->store($this->config->cacheStore());
    }

    private function key(Update $update): string
    {
        return 'whatsapp:webhook:'.$update->dedupeKey();
    }
}

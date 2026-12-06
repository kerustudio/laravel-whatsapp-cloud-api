<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\UpdateHandler;
use KeruStudio\WhatsAppCloudApi\Webhooks\Update;

/**
 * Handles one webhook update after Meta has had its 200.
 */
final class HandleWhatsAppUpdate implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    /**
     * @param  string|null  $phoneNumberId  the business number the update came to
     */
    public function __construct(
        public readonly Update $update,
        public readonly ?string $phoneNumberId = null,
    ) {}

    public function handle(UpdateHandler $handler): void
    {
        $handler->handle($this->update, $this->phoneNumberId);
    }
}

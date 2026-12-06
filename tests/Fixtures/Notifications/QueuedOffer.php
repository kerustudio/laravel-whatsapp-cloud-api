<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use KeruStudio\WhatsAppCloudApi\Laravel\Queue\RetryOnlyRetryableErrors;
use KeruStudio\WhatsAppCloudApi\Messages\Template;

final class QueuedOffer extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['whatsapp'];
    }

    /**
     * @return list<object>
     */
    public function middleware(object $notifiable, string $channel): array
    {
        return [new RetryOnlyRetryableErrors];
    }

    public function toWhatsApp(object $notifiable): Template
    {
        return Template::make()->name('weekend_offer', 'en_US');
    }
}

<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications;

use Illuminate\Notifications\Notification;
use KeruStudio\WhatsAppCloudApi\Laravel\Notifications\WhatsAppChannel;
use KeruStudio\WhatsAppCloudApi\Messages\Message;
use KeruStudio\WhatsAppCloudApi\Messages\Template;

final class WeekendOffer extends Notification
{
    public function __construct(
        private readonly bool $marketing = true,
        private readonly ?Message $message = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return [WhatsAppChannel::NAME];
    }

    public function toWhatsApp(object $notifiable): Message
    {
        return $this->message ?? Template::make()->name('weekend_offer', 'en_US');
    }

    public function whatsAppMarketing(object $notifiable): bool
    {
        return $this->marketing;
    }
}

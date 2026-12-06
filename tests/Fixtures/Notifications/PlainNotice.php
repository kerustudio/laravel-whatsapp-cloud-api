<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications;

use Illuminate\Notifications\Notification;
use KeruStudio\WhatsAppCloudApi\Laravel\Notifications\WhatsAppChannel;

final class PlainNotice extends Notification
{
    public function __construct(private readonly mixed $message = 'not a message') {}

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [WhatsAppChannel::class];
    }

    public function toWhatsApp(object $notifiable): mixed
    {
        return $this->message;
    }
}

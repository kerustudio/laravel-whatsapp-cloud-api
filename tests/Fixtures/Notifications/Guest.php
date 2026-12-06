<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications;

use Illuminate\Notifications\Notifiable;

final readonly class Guest
{
    use Notifiable;

    public function __construct(public ?string $phone = '+16505551234') {}

    public function routeNotificationForWhatsApp(): ?string
    {
        return $this->phone;
    }
}

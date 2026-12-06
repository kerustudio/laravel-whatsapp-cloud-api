<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications;

use Illuminate\Notifications\Notification;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Laravel\Notifications\WhatsAppChannel;
use KeruStudio\WhatsAppCloudApi\Messages\Message;
use KeruStudio\WhatsAppCloudApi\Messages\Template;
use KeruStudio\WhatsAppCloudApi\Messages\Text;

final class TableReady extends Notification
{
    public function __construct(
        private readonly ?Message $message = null,
        private readonly ClientContract|string|null $connection = null,
        private readonly bool $withTemplate = false,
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
        return $this->message ?? Text::make()->body('Your table is ready.');
    }

    public function toWhatsAppTemplate(object $notifiable): ?Template
    {
        return $this->withTemplate ? Template::make()->name('table_ready', 'en_US') : null;
    }

    public function whatsAppConnection(object $notifiable): ClientContract|string|null
    {
        return $this->connection;
    }
}

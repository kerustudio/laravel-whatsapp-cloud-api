<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Conversations;

use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\TextMessage;
use RuntimeException;

final class BookTable
{
    public function __invoke(TextMessage $message): void
    {
        WhatsApp::ask($message, Text::make()->body('For how many guests?'), self::class.'@guests', only: TextMessage::class);
    }

    public function guests(TextMessage $message): void
    {
        WhatsApp::ask($message, Text::make()->body('What time?'), self::class.'@time', with: ['guests' => (int) $message->body]);
    }

    public function time(TextMessage $message, int $guests): void
    {
        if ($message->body === 'never') {
            throw new RuntimeException('The booking system is down.');
        }

        WhatsApp::messages()->send(Text::to($message->chat())->body("Booked for {$guests} at {$message->body}."));
    }

    public function cancel(TextMessage $message): void
    {
        WhatsApp::messages()->send(Text::to($message->chat())->body('Cancelled.'));
    }
}

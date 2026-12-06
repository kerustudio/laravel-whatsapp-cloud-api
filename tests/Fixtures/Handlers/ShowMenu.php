<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Handlers;

use KeruStudio\WhatsAppCloudApi\Contracts\Resources\MessagesContract;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\TextMessage;

final readonly class ShowMenu
{
    public function __construct(private MessagesContract $messages) {}

    public function __invoke(TextMessage $message): void
    {
        $this->messages->send(Text::to($message->chat())->body('Here is our menu.'));
    }
}

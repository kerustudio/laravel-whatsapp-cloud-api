<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Console;

use Illuminate\Console\GeneratorCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'make:whatsapp-handler', description: 'Create a WhatsApp update handler class')]
final class MakeHandlerCommand extends GeneratorCommand
{
    protected $type = 'WhatsApp handler';

    protected function getStub(): string
    {
        return __DIR__.'/../../stubs/handler.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\WhatsApp';
    }
}

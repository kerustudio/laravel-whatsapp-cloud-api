<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Console;

use Illuminate\Console\GeneratorCommand;
use KeruStudio\WhatsAppCloudApi\Laravel\Flows\FlowsCrypto;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'make:whatsapp-flow', description: 'Create a WhatsApp flow endpoint class')]
final class MakeFlowCommand extends GeneratorCommand
{
    protected $type = 'WhatsApp flow';

    public function handle(): ?bool
    {
        $this->laravel->make(FlowsCrypto::class)->ensureInstalled();

        return parent::handle();
    }

    protected function getStub(): string
    {
        return __DIR__.'/../../stubs/flow.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\WhatsApp\Flows';
    }
}

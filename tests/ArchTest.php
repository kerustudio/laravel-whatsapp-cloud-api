<?php

declare(strict_types=1);
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;

arch()->preset()->php();

arch()->preset()->security();

arch('every file declares strict types')
    ->expect('KeruStudio\WhatsAppCloudApi\Laravel')
    ->toUseStrictTypes();

arch('classes are final')
    ->expect('KeruStudio\WhatsAppCloudApi\Laravel')
    ->classes()
    ->toBeFinal();

arch('exceptions belong to the core package\'s family')
    ->expect('KeruStudio\WhatsAppCloudApi\Laravel\Exceptions')
    ->toImplement(WhatsAppException::class);

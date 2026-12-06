<?php

declare(strict_types=1);

use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Handlers\ShowMenu;

WhatsApp::text('is this still available?', ShowMenu::class);

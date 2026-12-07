<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Console\Concerns;

use Illuminate\Console\Command;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppManager;

/**
 * The connections a command works on: those named with `--connection`, or every one, and
 * the webhook route's URL.
 *
 * @mixin Command
 */
trait SelectsConnections
{
    /**
     * @return list<string>
     */
    private function connections(WhatsAppManager $whatsapp): array
    {
        $only = array_values(array_filter(Arr::wrap($this->option('connection')), is_string(...)));

        return $only === [] ? $whatsapp->connectionNames() : $only;
    }

    private function webhookUrl(Router $router): ?string
    {
        $route = $router->getRoutes()->getByName('whatsapp.webhook');

        return $route === null ? null : $this->laravel->make('url')->to($route->uri());
    }
}

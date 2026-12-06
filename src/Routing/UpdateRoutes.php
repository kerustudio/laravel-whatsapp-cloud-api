<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Routing;

use Closure;
use Illuminate\Contracts\Container\Container;
use KeruStudio\WhatsAppCloudApi\Laravel\Conversations\Conversations;
use KeruStudio\WhatsAppCloudApi\Laravel\Conversations\Expectation;
use KeruStudio\WhatsAppCloudApi\Laravel\Webhooks\WebhookConfig;
use KeruStudio\WhatsAppCloudApi\Routing\Filter;
use KeruStudio\WhatsAppCloudApi\Routing\Router;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\IncomingMessage;
use KeruStudio\WhatsAppCloudApi\Webhooks\Update;
use Throwable;

/**
 * The routes for webhook updates, from routes/whatsapp.php or anywhere else. Each update
 * goes to the first route that matches, in the order they were added; incoming messages no
 * route matches go to the fallback.
 *
 * Handlers are called through the container like controller actions: a handler class with
 * `__invoke`, `[Handler::class, 'method']`, or a closure. They receive the update as any of
 * its types, such as `TextMessage` or `IncomingMessage`, the filter's named captures by
 * name or all of them as `array $captures`, and any service they ask for.
 *
 * @phpstan-import-type Handler from PendingRoute
 */
final class UpdateRoutes
{
    /** @var list<PendingRoute> */
    private array $routes = [];

    /** @var Handler|null */
    private Closure|string|array|null $fallback = null;

    private bool $loaded = false;

    public function __construct(
        private readonly Container $container,
        private readonly WebhookConfig $config,
        private readonly Conversations $conversations,
    ) {}

    /**
     * @param  Handler  $handler
     */
    public function on(Filter $filter, Closure|string|array $handler): PendingRoute
    {
        return $this->routes[] = new PendingRoute($filter, $handler);
    }

    /**
     * @param  Handler  $handler
     */
    public function fallback(Closure|string|array $handler): void
    {
        $this->fallback = $handler;
    }

    /**
     * Handles the update and says whether a route, the fallback or an expected reply took it.
     * Given the business number it came to, a message from a user a reply is expected from
     * goes to that conversation's handler first.
     */
    public function dispatch(Update $update, ?string $phoneNumberId = null): bool
    {
        $this->load();

        if ($update instanceof IncomingMessage && $phoneNumberId !== null && $this->continueConversation($update, $phoneNumberId)) {
            return true;
        }

        $router = Router::make();

        foreach ($this->routes as $route) {
            $router = $router->on($route->filter(), $this->caller($route->handler));
        }

        if ($this->fallback !== null) {
            $router = $router->fallback($this->caller($this->fallback));
        }

        return $router->handle($update);
    }

    private function continueConversation(IncomingMessage $message, string $phoneNumberId): bool
    {
        $expectation = $this->conversations->find($phoneNumberId, $message);

        if (! $expectation instanceof Expectation) {
            return false;
        }

        foreach ($this->routes as $route) {
            $captures = $route->isInterruptingConversations() ? $route->filter()->match($message) : null;

            if ($captures !== null) {
                $this->conversations->forget($phoneNumberId, $message);
                $this->caller($route->handler)($message, $captures);

                return true;
            }
        }

        if (! $expectation->accepts($message)) {
            return false;
        }

        $this->conversations->forget($phoneNumberId, $message);

        try {
            $this->container->call($expectation->handler, [...$this->parameters($message, []), ...$expectation->with]);
        } catch (Throwable $exception) {
            if (! $this->conversations->find($phoneNumberId, $message) instanceof Expectation) {
                $this->conversations->put($phoneNumberId, $message, $expectation);
            }

            throw $exception;
        }

        return true;
    }

    /**
     * @param  Handler  $handler
     * @return Closure(Update, array<array-key, mixed>): void
     */
    private function caller(Closure|string|array $handler): Closure
    {
        $callback = is_array($handler) ? "{$handler[0]}@{$handler[1]}" : $handler;

        return function (Update $update, array $captures) use ($callback): void {
            $this->container->call($callback, $this->parameters($update, $captures));
        };
    }

    /**
     * The update under each of its types, then the named captures by name and as a whole.
     *
     * @param  array<array-key, mixed>  $captures
     * @return array<string, mixed>
     */
    private function parameters(Update $update, array $captures): array
    {
        $parameters = [];

        foreach ([$update::class, ...class_parents($update), ...class_implements($update)] as $type) {
            $parameters[$type] = $update;
        }

        $named = array_filter($captures, static fn (mixed $value, int|string $name): bool => is_string($name) && is_string($value), ARRAY_FILTER_USE_BOTH);

        return [...$parameters, ...$named, 'captures' => $named];
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }

        $this->loaded = true;
        $file = $this->config->routesFile();

        if ($file !== null && is_file($file)) {
            (static function (string $file): void {
                require $file;
            })($file);
        }
    }
}

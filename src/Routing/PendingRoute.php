<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Routing;

use Closure;
use KeruStudio\WhatsAppCloudApi\Identity\Group;
use KeruStudio\WhatsAppCloudApi\Identity\User;
use KeruStudio\WhatsAppCloudApi\Routing\Filter;

/**
 * A route as it is registered, narrowed further by chaining, as in
 * `WhatsApp::text('menu', ShowMenu::class)->direct()`.
 *
 * @phpstan-type Handler Closure|class-string|array{class-string, string}
 */
final class PendingRoute
{
    /**
     * @param  Handler  $handler
     */
    public function __construct(
        private Filter $filter,
        public readonly Closure|string|array $handler,
    ) {}

    /**
     * Only updates from one-to-one chats.
     */
    public function direct(): self
    {
        $this->filter = $this->filter->direct();

        return $this;
    }

    /**
     * Only updates from groups, or from the given group.
     */
    public function inGroup(Group|string|null $group = null): self
    {
        $this->filter = $this->filter->inGroup($group);

        return $this;
    }

    /**
     * Only updates from the given users.
     */
    public function from(User ...$users): self
    {
        $this->filter = $this->filter->from(...$users);

        return $this;
    }

    /**
     * Only updates the callback accepts.
     */
    public function when(Closure $test): self
    {
        $this->filter = $this->filter->and(Filter::when($test));

        return $this;
    }

    public function filter(): Filter
    {
        return $this->filter;
    }
}

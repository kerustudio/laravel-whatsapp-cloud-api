<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel;

use Closure;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\Factory as HttpClientFactory;
use Illuminate\Support\Traits\ForwardsCalls;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidConnection;
use KeruStudio\WhatsAppCloudApi\Laravel\Routing\PendingRoute;
use KeruStudio\WhatsAppCloudApi\Laravel\Routing\UpdateRoutes;
use KeruStudio\WhatsAppCloudApi\Routing\Filter;
use KeruStudio\WhatsAppCloudApi\Testing\ClientFake;
use KeruStudio\WhatsAppCloudApi\WhatsApp;
use SensitiveParameter;

/**
 * Makes and keeps the client for each connection in config/whatsapp.php, and holds the
 * routes for webhook updates. Calls it doesn't know go to the current client: the default
 * connection, or while an update is handled, the number it came to. So
 * `WhatsApp::messages()` sends from the right number.
 *
 * Requests go through Laravel's HTTP client stack, so `Http::fake()`,
 * `Http::preventStrayRequests()` and global HTTP middleware apply to them.
 *
 * @mixin ClientContract
 *
 * @phpstan-import-type Handler from PendingRoute
 */
final class WhatsAppManager
{
    use ForwardsCalls;

    /** @var array<string, ClientContract> */
    private array $connections = [];

    private bool $faking = false;

    /** @var array<string, ClientFake> */
    private array $connectionFakes = [];

    /** @var array<string, ClientFake> */
    private array $builtFakes = [];

    private ?ClientContract $current = null;

    /** @var (Closure(string): ?ClientContract)|null */
    private ?Closure $phoneNumberResolver = null;

    public function __construct(
        private readonly Repository $config,
        private readonly HttpClientFactory $http,
        private readonly UpdateRoutes $routes,
    ) {}

    public function connection(?string $name = null): ClientContract
    {
        $name ??= $this->getDefaultConnection();

        if ($this->faking) {
            return $this->fakeFor($name);
        }

        return $this->connections[$name] ??= $this->client(ConnectionSettings::from($this->settings($name), $name));
    }

    /**
     * A client for settings kept outside config/whatsapp.php, such as a tenant's own number:
     * `access_token` and `phone_number_id`, and any other connection setting. Shared settings
     * fill in the rest. The client isn't kept, so build it once and reuse it.
     *
     * @param  array<string, mixed>  $settings
     */
    public function build(#[SensitiveParameter] array $settings): ClientContract
    {
        $settings = ConnectionSettings::from([...$this->sharedSettings(), ...$settings]);

        if ($this->faking) {
            return $this->builtFakes[$settings->phoneNumberId] ??= new ClientFake($settings->phoneNumberId);
        }

        return $this->client($settings);
    }

    /**
     * The client for a business number updates come to: the connection configured with it,
     * else the client your resolver gives, else the default connection.
     */
    public function forPhoneNumber(?string $phoneNumberId): ClientContract
    {
        if ($phoneNumberId === null) {
            return $this->connection();
        }

        foreach ($this->connectionNames() as $name) {
            if ($this->configuredPhoneNumberId($name) === $phoneNumberId) {
                return $this->connection($name);
            }
        }

        $resolved = $this->phoneNumberResolver instanceof Closure ? ($this->phoneNumberResolver)($phoneNumberId) : null;

        return $resolved ?? $this->connection();
    }

    /**
     * Gives the client for business numbers that aren't in config/whatsapp.php, such as a
     * tenant's, usually with `WhatsApp::build()`. Return null to use the default connection.
     *
     * @param  Closure(string): ?ClientContract  $resolver
     */
    public function resolvePhoneNumberUsing(Closure $resolver): void
    {
        $this->phoneNumberResolver = $resolver;
    }

    /**
     * Runs the callback with the facade and injected clients sending from the given client.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function within(ClientContract $client, Closure $callback): mixed
    {
        $previous = $this->current;
        $this->current = $client;

        try {
            return $callback();
        } finally {
            $this->current = $previous;
        }
    }

    /**
     * The client calls go to: the number an update came to while it is handled, else the
     * default connection.
     */
    public function current(): ClientContract
    {
        return $this->current ?? $this->connection();
    }

    /**
     * Routes the updates the filter matches to the handler.
     *
     * @param  Handler  $handler
     */
    public function on(Filter $filter, Closure|string|array $handler): PendingRoute
    {
        return $this->routes->on($filter, $handler);
    }

    /**
     * Routes text messages that are exactly one of the texts, ignoring case and spaces
     * around them.
     *
     * @param  string|list<string>  $texts
     * @param  Handler  $handler
     */
    public function text(string|array $texts, Closure|string|array $handler): PendingRoute
    {
        return $this->on(Filter::text(...(array) $texts), $handler);
    }

    /**
     * Routes text messages matching the regular expression; its named captures reach the
     * handler by name.
     *
     * @param  Handler  $handler
     */
    public function matches(string $pattern, Closure|string|array $handler): PendingRoute
    {
        return $this->on(Filter::matches($pattern), $handler);
    }

    /**
     * Routes button replies whose ID matches the pattern, where `*` stands for anything.
     *
     * @param  Handler  $handler
     */
    public function button(string $pattern, Closure|string|array $handler): PendingRoute
    {
        return $this->on(Filter::button($pattern), $handler);
    }

    /**
     * Routes list replies whose row ID matches the pattern, where `*` stands for anything.
     *
     * @param  Handler  $handler
     */
    public function listReply(string $pattern, Closure|string|array $handler): PendingRoute
    {
        return $this->on(Filter::listReply($pattern), $handler);
    }

    /**
     * Routes completed flows whose flow token matches the pattern.
     *
     * @param  Handler  $handler
     */
    public function flow(string $tokenPattern, Closure|string|array $handler): PendingRoute
    {
        return $this->on(Filter::flow($tokenPattern), $handler);
    }

    /**
     * Handles incoming messages no route matched.
     *
     * @param  Handler  $handler
     */
    public function fallback(Closure|string|array $handler): void
    {
        $this->routes->fallback($handler);
    }

    /**
     * Swaps every connection, and every client built from now on, for a fake that records
     * what is sent instead of calling Meta. Returns the default connection's fake.
     */
    public function fake(): ClientFake
    {
        $this->faking = true;
        $this->connectionFakes = [];
        $this->builtFakes = [];

        return $this->fakeFor($this->getDefaultConnection());
    }

    public function getDefaultConnection(): string
    {
        $name = $this->config->get('whatsapp.default');

        if (! is_string($name) || $name === '') {
            throw InvalidConnection::invalidDefault();
        }

        return $name;
    }

    public function setDefaultConnection(string $name): void
    {
        $this->config->set('whatsapp.default', $name);
    }

    /**
     * Forgets a connection's client, or every client, so the next call makes it again from
     * the current config.
     */
    public function purge(?string $name = null): void
    {
        if ($name === null) {
            $this->connections = [];

            return;
        }

        unset($this->connections[$name]);
    }

    /**
     * @param  array<array-key, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->forwardCallTo($this->current(), $method, $arguments);
    }

    private function client(ConnectionSettings $settings): ClientContract
    {
        $psr17 = new HttpFactory;

        $factory = WhatsApp::factory()
            ->withAccessToken($settings->accessToken)
            ->withPhoneNumberId($settings->phoneNumberId)
            ->withApiVersion($settings->apiVersion)
            ->withHttpClient($this->httpClient($settings), $psr17, $psr17);

        if ($settings->businessAccountId !== null) {
            $factory = $factory->withBusinessAccountId($settings->businessAccountId);
        }

        if ($settings->appId !== null) {
            $factory = $factory->withAppId($settings->appId);
        }

        return $factory->make();
    }

    private function httpClient(ConnectionSettings $settings): GuzzleClient
    {
        return new GuzzleClient([
            'handler' => $this->http->createPendingRequest()->buildHandlerStack(),
            'timeout' => $settings->timeout,
            'connect_timeout' => $settings->connectTimeout,
        ]);
    }

    private function fakeFor(string $name): ClientFake
    {
        if (isset($this->connectionFakes[$name])) {
            return $this->connectionFakes[$name];
        }

        $phoneNumberId = $this->configuredPhoneNumberId($name);

        return $this->connectionFakes[$name] = $phoneNumberId === null ? new ClientFake : new ClientFake($phoneNumberId);
    }

    private function configuredPhoneNumberId(string $name): ?string
    {
        $phoneNumberId = $this->settings($name)['phone_number_id'] ?? null;

        if (is_int($phoneNumberId)) {
            return (string) $phoneNumberId;
        }

        return is_string($phoneNumberId) && trim($phoneNumberId) !== '' ? trim($phoneNumberId) : null;
    }

    /**
     * @return list<string>
     */
    private function connectionNames(): array
    {
        $connections = $this->config->get('whatsapp.connections', []);

        return is_array($connections) ? array_map(strval(...), array_keys($connections)) : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function settings(string $name): array
    {
        $connection = $this->config->get("whatsapp.connections.{$name}");

        if (! is_array($connection)) {
            throw InvalidConnection::undefined($name);
        }

        return [...$this->sharedSettings(), ...$connection];
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedSettings(): array
    {
        return [
            'app_id' => $this->config->get('whatsapp.app_id'),
            'api_version' => $this->config->get('whatsapp.api_version'),
            'http' => $this->config->get('whatsapp.http'),
        ];
    }
}

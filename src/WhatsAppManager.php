<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel;

use Closure;
use DateInterval;
use DateTimeInterface;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\Factory as HttpClientFactory;
use Illuminate\Support\InteractsWithTime;
use Illuminate\Support\Traits\ForwardsCalls;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Contracts\PartnerClientContract;
use KeruStudio\WhatsAppCloudApi\Laravel\Conversations\Conversations;
use KeruStudio\WhatsAppCloudApi\Laravel\Conversations\Expectation;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidConnection;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidExpectation;
use KeruStudio\WhatsAppCloudApi\Laravel\Routing\PendingRoute;
use KeruStudio\WhatsAppCloudApi\Laravel\Routing\UpdateRoutes;
use KeruStudio\WhatsAppCloudApi\Laravel\Support\Settings;
use KeruStudio\WhatsAppCloudApi\Messages\Message;
use KeruStudio\WhatsAppCloudApi\Responses\Messages\SendResponse;
use KeruStudio\WhatsAppCloudApi\Routing\Filter;
use KeruStudio\WhatsAppCloudApi\Testing\ClientFake;
use KeruStudio\WhatsAppCloudApi\Testing\Partners\PartnerClientFake;
use KeruStudio\WhatsAppCloudApi\Webhooks\Calls\CallEvent;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\IncomingMessage;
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
    use InteractsWithTime;

    /** @var array<string, ClientContract> */
    private array $connections = [];

    private bool $faking = false;

    /** @var array<string, ClientFake> */
    private array $connectionFakes = [];

    /** @var array<string, ClientFake> */
    private array $builtFakes = [];

    private ?ClientContract $current = null;

    private ?PartnerClientContract $partner = null;

    private ?PartnerClientFake $partnerFake = null;

    /** @var (Closure(string): ?ClientContract)|null */
    private ?Closure $phoneNumberResolver = null;

    public function __construct(
        private readonly Repository $config,
        private readonly HttpClientFactory $http,
        private readonly UpdateRoutes $routes,
        private readonly Conversations $conversations,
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
     * The client for your app and business portfolio as a Tech Provider or Solution Partner,
     * from the `partner` settings in config/whatsapp.php.
     */
    public function partner(): PartnerClientContract
    {
        if ($this->faking) {
            return $this->partnerFake ??= $this->partnerFake();
        }

        return $this->partner ??= $this->partnerClient(PartnerSettings::from($this->partnerSettings()));
    }

    /**
     * A client for settings kept outside config/whatsapp.php, such as a tenant's own number:
     * `access_token` and `phone_number_id`, and any other connection setting. Shared settings
     * fill in the rest. Each call makes a new client.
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
     * Sets how the client for a business number that isn't in config/whatsapp.php is found,
     * such as a tenant's. A resolver that gives null leaves the default connection.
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
     * Routes call events: every one, or those of the given classes, such as
     * `CallConnected::class`.
     *
     * @param  class-string<CallEvent>|list<class-string<CallEvent>>  $events
     * @param  Handler  $handler
     */
    public function call(string|array $events, Closure|string|array $handler): PendingRoute
    {
        return $this->on(Filter::call(...(array) $events), $handler);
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
     * Sends the user's next message in this chat to the handler instead of the routes, for
     * replies such as "What time suits you?". Routes marked `interruptsConversations()`
     * still run first. The handler gets the reply, the given data by parameter name and any
     * service, and may expect the next reply in turn.
     *
     * Expectations are kept in the webhook cache store, so the data must serialise.
     *
     * @param  string|array{class-string, string}  $handler  An invokable class, `Class@method` or `[Class::class, 'method']`.
     * @param  array<string, mixed>  $with
     * @param  class-string<IncomingMessage>|list<class-string<IncomingMessage>>  $only  The message types to wait for; others go to the routes.
     * @param  DateTimeInterface|DateInterval|int  $ttl  How long to wait, in seconds or until a time.
     */
    public function expect(
        IncomingMessage $message,
        string|array $handler,
        array $with = [],
        string|array $only = [],
        DateTimeInterface|DateInterval|int $ttl = 3600,
    ): void {
        $expiresAt = $this->availableAt($ttl);

        if ($expiresAt <= $this->currentTime()) {
            throw InvalidExpectation::notInTheFuture();
        }

        $expectation = new Expectation($this->expectedHandler($handler), $with, $this->expectedTypes($only), $expiresAt);

        $this->conversations->put($this->current()->phoneNumberId(), $message, $expectation);
    }

    /**
     * Sends the question to the message's chat, then expects the reply.
     *
     * @param  string|array{class-string, string}  $handler  An invokable class, `Class@method` or `[Class::class, 'method']`.
     * @param  array<string, mixed>  $with
     * @param  class-string<IncomingMessage>|list<class-string<IncomingMessage>>  $only
     */
    public function ask(
        IncomingMessage $message,
        Message $question,
        string|array $handler,
        array $with = [],
        string|array $only = [],
        DateTimeInterface|DateInterval|int $ttl = 3600,
    ): SendResponse {
        $response = $this->current()->messages()->send($question->withRecipient($message->chat()));

        $this->expect($message, $handler, $with, $only, $ttl);

        return $response;
    }

    /**
     * Whether a reply is expected from the message's sender in its chat.
     */
    public function isExpecting(IncomingMessage $message): bool
    {
        return $this->conversations->find($this->current()->phoneNumberId(), $message) instanceof Expectation;
    }

    /**
     * Stops expecting a reply from the message's sender, so their next message goes to the
     * routes.
     */
    public function stopExpecting(IncomingMessage $message): void
    {
        $this->conversations->forget($this->current()->phoneNumberId(), $message);
    }

    /**
     * The names of the configured connections.
     *
     * @return list<string>
     */
    public function connectionNames(): array
    {
        $connections = $this->config->get('whatsapp.connections', []);

        return is_array($connections) ? array_map(strval(...), array_keys($connections)) : [];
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
        $this->partnerFake = null;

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
     * Forgets a connection's client, or every client and the partner client, so the next call
     * makes it again from the current config.
     */
    public function purge(?string $name = null): void
    {
        if ($name === null) {
            $this->connections = [];
            $this->partner = null;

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

    /**
     * @param  string|array{class-string, string}  $handler
     */
    private function expectedHandler(string|array $handler): string
    {
        [$class, $method] = is_array($handler) ? $handler : array_pad(explode('@', $handler, 2), 2, '__invoke');

        if (! class_exists($class) || ! method_exists($class, $method)) {
            throw InvalidExpectation::undefinedHandler($method === '__invoke' ? $class : "{$class}@{$method}");
        }

        return $method === '__invoke' ? $class : "{$class}@{$method}";
    }

    /**
     * @param  string|list<string>  $only
     * @return list<class-string<IncomingMessage>>
     */
    private function expectedTypes(string|array $only): array
    {
        $types = [];

        foreach (is_string($only) ? [$only] : $only as $type) {
            $types[] = is_a($type, IncomingMessage::class, true) ? $type : throw InvalidExpectation::notAMessageClass($type);
        }

        return $types;
    }

    private function client(ConnectionSettings $settings): ClientContract
    {
        $psr17 = new HttpFactory;

        $factory = WhatsApp::factory()
            ->withAccessToken($settings->accessToken)
            ->withPhoneNumberId($settings->phoneNumberId)
            ->withApiVersion($settings->apiVersion)
            ->withHttpClient($this->httpClient($settings->timeout, $settings->connectTimeout), $psr17, $psr17);

        if ($settings->businessAccountId !== null) {
            $factory = $factory->withBusinessAccountId($settings->businessAccountId);
        }

        if ($settings->appId !== null) {
            $factory = $factory->withAppId($settings->appId);
        }

        return $factory->make();
    }

    private function partnerClient(PartnerSettings $settings): PartnerClientContract
    {
        $psr17 = new HttpFactory;

        $factory = WhatsApp::factory()
            ->withAccessToken($settings->accessToken)
            ->withApiVersion($settings->apiVersion)
            ->withHttpClient($this->httpClient($settings->timeout, $settings->connectTimeout), $psr17, $psr17);

        if ($settings->appId !== null) {
            $factory = $factory->withAppId($settings->appId);
        }

        if ($settings->appSecret !== null) {
            $factory = $factory->withAppSecret($settings->appSecret);
        }

        if ($settings->businessId !== null) {
            $factory = $factory->withBusinessId($settings->businessId);
        }

        return $factory->makePartner();
    }

    private function httpClient(float $timeout, float $connectTimeout): GuzzleClient
    {
        return new GuzzleClient([
            'handler' => $this->http->createPendingRequest()->buildHandlerStack(),
            'laravel_data' => [],
            'on_stats' => static function (): void {},
            'timeout' => $timeout,
            'connect_timeout' => $connectTimeout,
        ]);
    }

    /**
     * A fake with the configured app and business portfolio IDs, where they are set.
     */
    private function partnerFake(): PartnerClientFake
    {
        $partner = $this->config->get('whatsapp.partner');
        $settings = new Settings(is_array($partner) ? [...$this->sharedSettings(), ...$partner] : $this->sharedSettings(), 'The WhatsApp partner client');
        $appId = $settings->optional('app_id');
        $businessId = $settings->optional('business_id');

        return match (true) {
            $appId !== null && $businessId !== null => new PartnerClientFake($appId, $businessId),
            $appId !== null => new PartnerClientFake(appId: $appId),
            $businessId !== null => new PartnerClientFake(businessId: $businessId),
            default => new PartnerClientFake,
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    private function partnerSettings(): array
    {
        $partner = $this->config->get('whatsapp.partner');

        if (! is_array($partner) || ($partner['access_token'] ?? null) === null) {
            throw InvalidConnection::partnerNotConfigured();
        }

        return [...$this->sharedSettings(), 'app_secret' => $this->config->get('whatsapp.webhook.app_secret'), ...$partner];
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

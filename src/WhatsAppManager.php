<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\Factory as HttpClientFactory;
use Illuminate\Support\Traits\ForwardsCalls;
use KeruStudio\WhatsAppCloudApi\Contracts\ClientContract;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidConnection;
use KeruStudio\WhatsAppCloudApi\Testing\ClientFake;
use KeruStudio\WhatsAppCloudApi\WhatsApp;
use SensitiveParameter;

/**
 * Makes and keeps the client for each connection in config/whatsapp.php. Calls it doesn't
 * know go to the default connection, so `WhatsApp::messages()` sends from it.
 *
 * Requests go through Laravel's HTTP client stack, so `Http::fake()`,
 * `Http::preventStrayRequests()` and global HTTP middleware apply to them.
 *
 * @mixin ClientContract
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

    public function __construct(
        private readonly Repository $config,
        private readonly HttpClientFactory $http,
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
        return $this->forwardCallTo($this->connection(), $method, $arguments);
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

        $phoneNumberId = $this->settings($name)['phone_number_id'] ?? null;

        return $this->connectionFakes[$name] = is_string($phoneNumberId) && $phoneNumberId !== ''
            ? new ClientFake($phoneNumberId)
            : new ClientFake;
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

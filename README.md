# WhatsApp Cloud API for Laravel

Laravel integration for [`kerustudio/whatsapp-cloud-api-php`](https://github.com/kerustudio/whatsapp-cloud-api-php):
named connections for each business phone number, a facade, container bindings and fakes
for your tests. Messages, templates, flows and webhooks are built with the core package; see
[its guides](https://github.com/kerustudio/whatsapp-cloud-api-php#guides).

- [Requirements](#requirements)
- [Installation](#installation)
- [Sending messages](#sending-messages)
- [Several phone numbers](#several-phone-numbers)
- [Numbers kept in your database](#numbers-kept-in-your-database)
- [Dependency injection](#dependency-injection)
- [HTTP](#http)
- [Testing](#testing)

## Requirements

- PHP 8.2 or later
- Laravel 12 or 13

## Installation

```bash
composer require kerustudio/laravel-whatsapp-cloud-api
```

Add your credentials to `.env`. They are in your app's WhatsApp settings in the Meta
developer dashboard; use a system user access token, since user tokens expire.

```dotenv
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_BUSINESS_ACCOUNT_ID=
WHATSAPP_APP_ID=
```

The business account ID is needed for templates and flows, and the app ID for resumable
uploads. To change anything else, publish the config:

```bash
php artisan vendor:publish --tag=whatsapp-config
```

## Sending messages

The `WhatsApp` facade sends from the default connection:

```php
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Messages\Template;
use KeruStudio\WhatsAppCloudApi\Messages\Text;

WhatsApp::messages()->send(Text::to('+16505551234')->body('Your table is ready.'));

WhatsApp::messages()->send(
    Template::to('+16505551234')
        ->name('order_shipped', 'en_US')
        ->body(['order_number' => 'A-1024']),
);
```

Every resource of the core client is there: `WhatsApp::templates()`, `WhatsApp::media()`,
`WhatsApp::flows()`, `WhatsApp::groups()` and the rest.

## Several phone numbers

Each phone number you send from is a connection in `config/whatsapp.php`. The app ID, API
version and HTTP timeouts are shared, and any connection can set its own:

```php
'connections' => [

    'main' => [
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
    ],

    'support' => [
        'access_token' => env('WHATSAPP_SUPPORT_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_SUPPORT_PHONE_NUMBER_ID'),
        'api_version' => 'v26.0',
    ],

],
```

```php
WhatsApp::connection('support')->messages()->send(Text::to('+16505551234')->body('How can we help?'));
```

Each connection's client is made once and reused. `WhatsApp::setDefaultConnection('support')`
changes the default, and `WhatsApp::purge()` forgets the clients after a config change.

## Numbers kept in your database

When each tenant has its own number, build a client from their settings. Anything left out,
such as the API version, comes from the shared config:

```php
$whatsapp = WhatsApp::build([
    'access_token' => $business->whatsapp_access_token,
    'phone_number_id' => $business->whatsapp_phone_number_id,
    'business_account_id' => $business->whatsapp_business_account_id,
]);

$whatsapp->messages()->send(Text::to($customer->phone)->body('See you at 3pm.'));
```

Built clients aren't kept, so build one per tenant and reuse it.

## Dependency injection

`ClientContract` and every resource contract resolve to the default connection:

```php
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\MessagesContract;
use KeruStudio\WhatsAppCloudApi\Messages\Text;

final class TableNotifier
{
    public function __construct(private MessagesContract $messages) {}

    public function ready(string $phone): void
    {
        $this->messages->send(Text::to($phone)->body('Your table is ready.'));
    }
}
```

## HTTP

Requests go through Laravel's HTTP client stack, so `Http::fake()`,
`Http::preventStrayRequests()` and global HTTP middleware apply to them. A connection takes
up Laravel's HTTP fakes when its client is first made, so call `Http::fake()` before the
first WhatsApp call in a test. Timeouts are set in seconds under `http` in the config.

## Testing

`WhatsApp::fake()` swaps every connection, and every client built afterwards, for a fake that
records what is sent instead of calling Meta:

```php
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Messages\Text;

it('tells the guest their table is ready', function () {
    WhatsApp::fake();

    $this->post('/tables/12/ready');

    WhatsApp::assertSent(Text::class, fn (Text $text) => $text->getBody() === 'Your table is ready.');
    WhatsApp::assertSentTo('+16505551234');
});
```

Each connection has its own fake, so assert on the one you expect:
`WhatsApp::connection('support')->assertNothingSent()`. Built clients are faked by phone
number. Injected contracts resolve to the fakes too. See the core's
[testing guide](https://github.com/kerustudio/whatsapp-cloud-api-php/blob/main/docs/testing.md)
for every assertion and the resource fakes.

## License

The MIT License. See [LICENSE](LICENSE).

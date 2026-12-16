# WhatsApp Cloud API for Laravel

Laravel integration for [`kerustudio/whatsapp-cloud-api-php`](https://github.com/kerustudio/whatsapp-cloud-api-php):
named connections for each business phone number, a facade, container bindings and fakes
for your tests. Messages, templates, flows and webhooks are built with the core package; see
[its guides](https://github.com/kerustudio/whatsapp-cloud-api-php#guides).

> An open-source community package by [Keru Studios](https://github.com/kerustudio), built on Meta's official WhatsApp Cloud API.

- [Requirements](#requirements)
- [Installation](#installation)
- [Sending messages](#sending-messages)
- [Several phone numbers](#several-phone-numbers)
- [Numbers kept in your database](#numbers-kept-in-your-database)
- [Dependency injection](#dependency-injection)
- [Notifications](#notifications)
- [Receiving webhooks](#receiving-webhooks)
- [Routing updates](#routing-updates)
- [Calls](#calls)
- [Conversations](#conversations)
- [Flow endpoints](#flow-endpoints)
- [Tech Providers and Solution Partners](#tech-providers-and-solution-partners)
- [Commands](#commands)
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

## Notifications

Send notifications through the `whatsapp` channel. `toWhatsApp()` returns any message without
a recipient; the notifiable gives the number:

```php
use Illuminate\Notifications\Notification;
use KeruStudio\WhatsAppCloudApi\Messages\Template;
use KeruStudio\WhatsAppCloudApi\Messages\Text;

final class TableReady extends Notification
{
    public function via(object $notifiable): array
    {
        return ['whatsapp'];
    }

    public function toWhatsApp(object $notifiable): Text
    {
        return Text::make()->body('Your table is ready.');
    }

    public function toWhatsAppTemplate(object $notifiable): Template
    {
        return Template::make()->name('table_ready', 'en_US');
    }
}
```

```php
final class Guest extends Model
{
    use Notifiable;

    public function routeNotificationForWhatsApp(): ?string
    {
        return $this->phone;
    }
}

$guest->notify(new TableReady);
Notification::route('whatsapp', '+256772123456')->notify(new TableReady);
```

- **No number, no message.** Notifiables whose route is null are skipped. The route may also
  be a `User`, `Bsuid` or `Group`, and a message that names its own recipient keeps it.
- **The 24-hour window.** Free-form messages only reach users who wrote in the last 24
  hours. When Meta refuses one, the template from `toWhatsAppTemplate()` goes instead; leave
  the method out, or return null, to let the error through.
- **Which number sends.** Notifications go from the default connection, or from the number an
  update came to while it is handled. `whatsAppConnection($notifiable)` may name another
  connection or return a client, such as a tenant's from `WhatsApp::build()`.

Queued notifications retry on failure, but most WhatsApp errors won't go away on their own:
a user who stopped marketing messages stays opted out. `RetryOnlyRetryableErrors` fails the
job at once on those, and leaves rate limits, outages and network failures to the retries:

```php
use KeruStudio\WhatsAppCloudApi\Laravel\Queue\RetryOnlyRetryableErrors;

final class WeekendOffer extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function middleware(object $notifiable, string $channel): array
    {
        return [new RetryOnlyRetryableErrors];
    }

    // via(), toWhatsApp()…
}
```

The same middleware works on your own jobs that send messages.

Marketing notifications can go through the
[Marketing Messages API](https://github.com/kerustudio/whatsapp-cloud-api-php/blob/main/docs/marketing-messages.md),
which Meta optimizes for delivery. Return true from `whatsAppMarketing()`, and a marketing
template from `toWhatsApp()`:

```php
final class WeekendOffer extends Notification
{
    public function toWhatsApp(object $notifiable): Template
    {
        return Template::make()->name('weekend_offer', 'en_US');
    }

    public function whatsAppMarketing(object $notifiable): bool
    {
        return true;
    }

    // via()…
}
```

Any other kind of message throws `InvalidNotification`, since the API takes only templates.

## Receiving webhooks

Register the endpoint, in `routes/api.php` or `routes/web.php` (it is left out of CSRF
protection):

```php
Route::whatsappWebhook('whatsapp/webhook');
```

Then set the callback URL and a verify token of your choosing in your app's WhatsApp
settings, and add both secrets to `.env`:

```dotenv
WHATSAPP_WEBHOOK_VERIFY_TOKEN=
WHATSAPP_APP_SECRET=
```

The endpoint answers Meta's verification request, refuses payloads your app didn't sign,
and queues a `HandleWhatsAppUpdate` job for each update, so Meta gets its 200 at once:

- **Duplicates are skipped.** Meta may send an update more than once, for up to 7 days, so
  handled updates are remembered in the cache for as long.
- **Failures are retried.** With `WHATSAPP_WEBHOOK_QUEUE_CONNECTION=sync`, updates are
  handled within the request; one that fails is answered with an error so Meta sends it
  again. On a real queue, failed jobs are retried by the queue.
- **Secrets can be rotated.** List the old ones in `WHATSAPP_PREVIOUS_APP_SECRETS` until
  Meta signs with the new one.

## Routing updates

Publish `routes/whatsapp.php` and route updates the way you route web requests:

```bash
php artisan vendor:publish --tag=whatsapp-routes
```

```php
use App\WhatsApp\ConfirmBooking;
use App\WhatsApp\ReceivePhoto;
use App\WhatsApp\SendHelp;
use App\WhatsApp\ShowMenu;
use App\WhatsApp\TrackOrder;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Routing\Filter;

WhatsApp::text('menu', ShowMenu::class)->direct();
WhatsApp::matches('/^track (?<order>A\d+)$/i', TrackOrder::class);
WhatsApp::button('confirm_*', ConfirmBooking::class);
WhatsApp::on(Filter::media(), ReceivePhoto::class)->inGroup();
WhatsApp::fallback(SendHelp::class);
```

Each update goes to the first route that matches; incoming messages no route matches go to
the fallback. Besides `text()`, `matches()`, `button()`, `listReply()` and `flow()`, any
filter of the core package works with `on()`, and a route can be narrowed with `direct()`,
`inGroup()`, `from()` and `when()`.

Handlers are called like controller actions: an invokable class, `[Handler::class,
'method']` or a closure. They receive the update as whichever of its types they ask for,
named captures by name, and any service:

```php
namespace App\WhatsApp;

use App\Models\Order;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\TextMessage;

final class TrackOrder
{
    public function __invoke(TextMessage $message, string $order): void
    {
        $status = Order::where('number', $order)->value('status') ?? 'not found';

        WhatsApp::messages()->send(Text::to($message->chat())->body("Order {$order}: {$status}."));
    }
}
```

**Replies go out from the number the message came to.** While an update is handled, the
facade and injected clients send from the connection configured with that number. For
numbers kept in your database, tell the package how to find them, for example in a service
provider:

```php
WhatsApp::resolvePhoneNumberUsing(fn (string $phoneNumberId) => ($business = Business::firstWhere('whatsapp_phone_number_id', $phoneNumberId))
    ? WhatsApp::build([
        'access_token' => $business->whatsapp_access_token,
        'phone_number_id' => $phoneNumberId,
    ])
    : null);
```

Numbers neither configured nor resolved use the default connection.
`WhatsApp::within($client, fn () => ...)` gives the same behaviour to your own code.

Every update is also fired as a Laravel event, for listeners and `Event::fake()`. Listen for
its class, such as `TextMessage` or `TemplateStatusUpdate`, or for the `Update` interface;
Laravel doesn't fire events to listeners of a parent class like `IncomingMessage`.

## Calls

Call events route like messages. `WhatsApp::call()` takes the event classes, or an empty
list for every call event:

```php
use App\WhatsApp\AnswerCall;
use KeruStudio\WhatsAppCloudApi\Webhooks\Calls\CallConnected;
use KeruStudio\WhatsAppCloudApi\Webhooks\Calls\CallTerminated;

WhatsApp::call(CallConnected::class, AnswerCall::class);
WhatsApp::call(CallTerminated::class, [CallLog::class, 'record']);
```

The handler answers through the number that was called, like a reply to a message:

```php
namespace App\WhatsApp;

use App\Calls\MediaServer;
use KeruStudio\WhatsAppCloudApi\Contracts\Resources\CallsContract;
use KeruStudio\WhatsAppCloudApi\Webhooks\Calls\CallConnected;

final class AnswerCall
{
    public function __invoke(CallConnected $call, CallsContract $calls, MediaServer $media): void
    {
        $answer = $media->answer($call->session);

        $calls->preAccept($call->id, $answer);
        $calls->accept($call->id, $answer);
    }
}
```

The WebRTC answer, an `Sdp`, comes from your own media server. See the core's
[calling guide](https://github.com/kerustudio/whatsapp-cloud-api-php/blob/main/docs/calling.md)
for the settings, permissions and every call event.

## Conversations

To ask a question and handle the answer, send the user's next message to a handler instead of
the routes:

```php
namespace App\WhatsApp;

use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\TextMessage;

final class BookTable
{
    public function __invoke(TextMessage $message): void
    {
        WhatsApp::ask($message, Text::make()->body('For how many guests?'), self::class.'@guests', only: TextMessage::class);
    }

    public function guests(TextMessage $message): void
    {
        WhatsApp::ask($message, Text::make()->body('What time?'), self::class.'@time', with: ['guests' => (int) $message->body]);
    }

    public function time(TextMessage $message, int $guests): void
    {
        WhatsApp::messages()->send(Text::to($message->chat())->body("Booked for {$guests} at {$message->body}."));
    }
}
```

```php
WhatsApp::text('book', BookTable::class);
WhatsApp::text('cancel', CancelBooking::class)->interruptsConversations();
```

`ask()` sends the question to the message's chat and waits for the reply; `expect()` only
waits. The handler is an invokable class, `Class@method` or `[Class::class, 'method']`,
and gets the reply, the `with` data by name and any service.

- **One user, one chat, one number.** A reply is expected from the user who wrote, in that
  chat, at the business number it came to. They are recognised by phone number or BSUID.
- **Other messages go to the routes.** With `only:`, messages of other types are routed
  as usual while the wait goes on. Routes marked `interruptsConversations()` run first and
  end the wait, for words such as "cancel" or "menu".
- **Waits end.** After an hour by default; pass `ttl:` in seconds, a `DateInterval` or a
  date. `WhatsApp::isExpecting($message)` and `WhatsApp::stopExpecting($message)` check and
  end it yourself.
- **Failures are retried.** When the handler throws, the wait is kept for the update's retry.

Waits are kept in the webhook cache store, so the `with` data must serialise, and the handler
can't be a closure.

## Flow endpoints

Flows that load their screens' data from your app call an endpoint, encrypted with your
business's key. The encryption is in a separate package, so install it only if you use
endpoints, and follow [its setup](https://github.com/kerustudio/laravel-whatsapp-flows-crypto#installation)
for the key pair:

```bash
composer require kerustudio/laravel-whatsapp-flows-crypto
php artisan make:whatsapp-flow BookingFlow
```

Register the endpoint, then set its URL on the flow:

```php
use App\WhatsApp\Flows\BookingFlow;

Route::whatsappFlow('whatsapp/flows/booking', BookingFlow::class);
```

Requests are checked, decrypted, and answered encrypted. Pings and error notifications are
answered for you; the class answers the rest. `init()` runs when the user opens the flow,
`dataExchange()` when a screen sends its data and `back()` when they go back, if the flow
refreshes on back. Each is called through the container, with the screen, data, flow token
and any service it asks for:

```php
namespace App\WhatsApp\Flows;

use App\Models\Booking;
use App\Models\Slot;
use KeruStudio\WhatsAppFlowsCrypto\DecryptedRequest;
use KeruStudio\WhatsAppFlowsCrypto\Laravel\Http\FlowResponse;

final class BookingFlow
{
    public function init(DecryptedRequest $flow): FlowResponse
    {
        return FlowResponse::screen('BOOKING', ['slots' => Slot::available()->pluck('time')]);
    }

    public function dataExchange(string $screen, array $data): FlowResponse
    {
        return $screen === 'CONFIRM'
            ? FlowResponse::close(['booking' => Booking::create($data)->reference])
            : FlowResponse::screen('CONFIRM', ['time' => $data['time']]);
    }
}
```

`FlowResponse::close()` ends the flow and sends its params to your webhook, as a
`FlowReply` you can route with `WhatsApp::flow()`. Without the crypto package,
`Route::whatsappFlow()` and the generator say what to install.

## Tech Providers and Solution Partners

`WhatsApp::partner()` is the core's
[partner client](https://github.com/kerustudio/whatsapp-cloud-api-php/blob/main/docs/partners.md),
for Embedded Signup, customer accounts, pre-verified numbers, multi-partner solutions and
lines of credit. It takes a system user token and your business portfolio's ID:

```dotenv
WHATSAPP_PARTNER_ACCESS_TOKEN=
WHATSAPP_PARTNER_BUSINESS_ID=
```

It shares `WHATSAPP_APP_ID`, the webhook's `WHATSAPP_APP_SECRET`, the API version and the
HTTP timeouts. Any of them can be set under `partner` in the config instead.

```php
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;

$token = WhatsApp::partner()->signup()->exchangeCode($request->input('code'));

$customer = WhatsApp::build([
    'access_token' => $token,
    'phone_number_id' => $request->input('phone_number_id'),
    'business_account_id' => $request->input('waba_id'),
]);
```

`PartnerClientContract` resolves to the same client. Solution and onboarding webhooks
arrive as updates and route like the others, such as
`WhatsApp::on(Filter::of(PartnerSolutionUpdate::class), …)`.

## Commands

```bash
php artisan whatsapp:check
```

Asks Meta about each connection's phone number, which proves its token, ID and API version,
and checks the webhook route and secrets. It exits with an error when anything fails, so it
can run in a deployment; `--connection=main` checks only the ones named. It also shows a
display name awaiting review, and warns when Meta sends a number's webhooks somewhere other
than this app's route.

```bash
php artisan whatsapp:subscribe
```

Subscribes your app to each connection's business account, with the webhook route as the
account's callback URL. Meta checks the URL with your verify token straight away, so the app
must be reachable over HTTPS. `--phone-number` sets the URL on each phone number instead,
`--url=` gives another URL, and `--connection=main` limits it to the ones named.

`php artisan make:whatsapp-handler ShowMenu` creates an update handler in `app/WhatsApp`, and
`make:whatsapp-flow` a [flow endpoint](#flow-endpoints).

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
for every assertion and the resource fakes. `WhatsApp::partner()` gives a
`PartnerClientFake` while faking, with the configured app and business portfolio IDs.

To test your routes and conversations, use the `InteractsWithWhatsApp` trait in your test
case and receive messages as a user would send them:

```php
use KeruStudio\WhatsAppCloudApi\Laravel\Testing\InteractsWithWhatsApp;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithWhatsApp;
}
```

```php
it('books a table', function () {
    WhatsApp::fake();

    $this->receiveWhatsApp('book')
        ->receiveWhatsApp('4')
        ->receiveWhatsApp('19:00');

    WhatsApp::assertSent(Text::class, fn (Text $text) => $text->getBody() === 'Booked for 4 at 19:00.');
});
```

`receiveWhatsApp()` takes a text, or any message object as in Meta's webhook, such as
`['type' => 'image', 'image' => [...]]`, with optional `from:`, `to:` and `group:`. It runs
the routes, waits and events at once. `receiveWhatsAppWebhook(WebhookPayload::message(...))`
posts a signed payload through the whole webhook instead, queue and duplicate check included.

## License

The MIT License. See [LICENSE](LICENSE).

## Disclaimer

This is a community package, maintained by Keru Studios. It is not affiliated with,
endorsed by or sponsored by Meta Platforms, Inc. WhatsApp and Meta are trademarks of Meta
Platforms, Inc.

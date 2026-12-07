<?php

declare(strict_types=1);

use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use KeruStudio\WhatsAppCloudApi\Exceptions\GraphException;
use KeruStudio\WhatsAppCloudApi\Exceptions\OutsideCustomerServiceWindow;
use KeruStudio\WhatsAppCloudApi\Identity\Group;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidNotification;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications\Guest;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications\PlainNotice;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications\TableReady;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications\WeekendOffer;
use KeruStudio\WhatsAppCloudApi\Messages\Template;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Responses\Messages\SendResponse;

function outsideTheWindow(): GraphException
{
    return GraphException::from(['code' => 131047, 'message' => 'Re-engagement message'], 400);
}

it('sends the notification to the notifiable\'s number', function (): void {
    WhatsApp::fake();
    Event::fake([NotificationSent::class]);

    (new Guest)->notify(new TableReady);

    WhatsApp::assertSent(Text::class, static fn (Text $text): bool => $text->getBody() === 'Your table is ready.');
    WhatsApp::assertSentTo('+16505551234');
    Event::assertDispatched(NotificationSent::class, static fn (NotificationSent $event): bool => $event->channel === 'whatsapp'
        && $event->response instanceof SendResponse);
});

it('sends on-demand notifications', function (): void {
    WhatsApp::fake();

    Notification::route('whatsapp', '+256772123456')->notify(new TableReady);

    WhatsApp::assertSentTo('+256772123456');
});

it('accepts the channel class in via()', function (): void {
    WhatsApp::fake();

    (new Guest)->notify(new PlainNotice(Text::make()->body('Hello')));

    WhatsApp::assertSent(Text::class);
});

it('skips notifiables without a number', function (): void {
    WhatsApp::fake();

    (new Guest(phone: null))->notify(new TableReady);

    WhatsApp::assertNothingSent();
});

it('keeps a recipient the message names itself', function (): void {
    WhatsApp::fake();

    (new Guest(phone: null))->notify(new TableReady(Text::to(Group::id('Y2FwaV9ncm91cDox'))->body('Table 12 is free.')));

    WhatsApp::assertSentTo(Group::id('Y2FwaV9ncm91cDox'));
});

it('sends from the connection the notification names', function (): void {
    WhatsApp::fake();

    (new Guest)->notify(new TableReady(connection: 'support'));

    WhatsApp::assertNothingSent();
    WhatsApp::connection('support')->assertSent(Text::class);
});

it('sends from a client the notification gives, such as a tenant\'s', function (): void {
    WhatsApp::fake();
    $tenant = WhatsApp::build(['access_token' => 'tenant-token', 'phone_number_id' => '106540352242999']);

    (new Guest)->notify(new TableReady(connection: $tenant));

    $tenant->assertSent(Text::class);
});

it('sends from the number an update came to while it is handled', function (): void {
    WhatsApp::fake();

    WhatsApp::within(WhatsApp::connection('support'), static fn () => (new Guest)->notify(new TableReady));

    WhatsApp::connection('support')->assertSent(Text::class);
});

it('falls back to the template once the 24-hour window has closed', function (): void {
    WhatsApp::fake()->failNextWith(outsideTheWindow());

    (new Guest)->notify(new TableReady(withTemplate: true));

    WhatsApp::assertNotSent(Text::class);
    WhatsApp::assertSent(Template::class, static fn (Template $template): bool => $template->getName() === 'table_ready');
    WhatsApp::assertSentTo('+16505551234', Template::class);
});

it('lets the error through when there is no template to fall back to', function (): void {
    WhatsApp::fake()->failNextWith(outsideTheWindow());

    expect(fn () => (new Guest)->notify(new TableReady))->toThrow(OutsideCustomerServiceWindow::class);
});

it('explains notifications it can\'t send', function (Closure $send, string $message): void {
    WhatsApp::fake();

    expect($send)->toThrow(InvalidNotification::class, $message);
})->with([
    'not a message' => [fn () => (new Guest)->notify(new PlainNotice), 'PlainNotice::toWhatsApp() must return a message, such as Text::make(), not string.'],
    'a bad route' => [fn () => Notification::route('whatsapp', 16505551234)->notify(new TableReady), 'routeNotificationForWhatsApp() must return a phone number, User, Bsuid, Group or Recipient, not int.'],
    'a bad connection' => [fn () => (new Guest)->notify(new class extends Illuminate\Notifications\Notification
    {
        public function via(object $notifiable): array
        {
            return ['whatsapp'];
        }

        public function toWhatsApp(object $notifiable): Text
        {
            return Text::make()->body('Hi');
        }

        public function whatsAppConnection(object $notifiable): int
        {
            return 2;
        }
    }), 'whatsAppConnection() must return a connection name or a client, not int.'],
    'no toWhatsApp' => [fn () => (new Guest)->notify(new class extends Illuminate\Notifications\Notification
    {
        public function via(object $notifiable): array
        {
            return ['whatsapp'];
        }
    }), 'needs a toWhatsApp() method returning a message.'],
]);

it('sends marketing notifications through the Marketing Messages API', function (): void {
    $whatsapp = WhatsApp::fake();

    (new Guest)->notify(new WeekendOffer);
    (new Guest)->notify(new WeekendOffer(marketing: false));

    expect($whatsapp->marketingMessages()->sent())->toHaveCount(1)
        ->and($whatsapp->marketingMessages()->sent()[0]->template->recipient())->not->toBeNull();

    WhatsApp::assertSentTimes(Template::class, 1);
});

it('refuses marketing notifications that are not templates', function (): void {
    WhatsApp::fake();

    (new Guest)->notify(new WeekendOffer(message: Text::make()->body('50% off this weekend')));
})->throws(InvalidNotification::class, 'takes only templates');

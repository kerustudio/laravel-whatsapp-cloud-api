<?php

declare(strict_types=1);

use KeruStudio\WhatsAppCloudApi\Identity\Bsuid;
use KeruStudio\WhatsAppCloudApi\Identity\User;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidExpectation;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Conversations\BookTable;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\IncomingMessage;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\TextMessage;

beforeEach(function (): void {
    WhatsApp::fake();
    WhatsApp::text('book', BookTable::class);
    WhatsApp::text('cancel', [BookTable::class, 'cancel'])->interruptsConversations();
    WhatsApp::fallback(static function (IncomingMessage $message): void {
        WhatsApp::messages()->send(Text::to($message->chat())->body('Here is our menu.'));
    });
});

/**
 * @return list<string>
 */
function sentTexts(?string $connection = null): array
{
    return array_map(static fn (Text $text): string => $text->getBody(), WhatsApp::connection($connection)->sent(Text::class));
}

it('sends each reply to the handler that asked for it, with its data', function (): void {
    $this->receiveWhatsApp('book')
        ->receiveWhatsApp('4')
        ->receiveWhatsApp('19:00');

    expect(sentTexts())->toBe(['For how many guests?', 'What time?', 'Booked for 4 at 19:00.']);
});

it('goes back to the routes once the reply is handled', function (): void {
    $this->receiveWhatsApp('book')->receiveWhatsApp('4')->receiveWhatsApp('19:00')->receiveWhatsApp('19:00');

    expect(sentTexts())->toHaveCount(4)
        ->and(sentTexts()[3])->toBe('Here is our menu.');
});

it('leaves other message types to the routes and keeps waiting', function (): void {
    $this->receiveWhatsApp('book')
        ->receiveWhatsApp(['type' => 'image', 'image' => ['id' => '1479537139650973', 'mime_type' => 'image/jpeg']])
        ->receiveWhatsApp('2');

    expect(sentTexts())->toBe(['For how many guests?', 'Here is our menu.', 'What time?']);
});

it('lets interrupting routes end the conversation', function (): void {
    $this->receiveWhatsApp('book')->receiveWhatsApp('cancel')->receiveWhatsApp('4');

    expect(sentTexts())->toBe(['For how many guests?', 'Cancelled.', 'Here is our menu.']);
});

it('stops waiting once the time is up', function (): void {
    $this->receiveWhatsApp('book');
    $this->travel(61)->minutes();
    $this->receiveWhatsApp('4');

    expect(sentTexts())->toBe(['For how many guests?', 'Here is our menu.']);
});

it('keeps each user, chat and business number apart', function (): void {
    $this->receiveWhatsApp('book')
        ->receiveWhatsApp('4', from: '+256772123456')
        ->receiveWhatsApp('4', group: 'Y2FwaV9ncm91cDox')
        ->receiveWhatsApp('4', to: '106540352242923');

    expect(sentTexts())->toBe(['For how many guests?', 'Here is our menu.', 'Here is our menu.'])
        ->and(sentTexts('support'))->toBe(['Here is our menu.']);
});

it('recognises the user by phone number or BSUID', function (): void {
    $bsuid = 'US.13491208655302741918';

    $this->receiveWhatsApp('book', from: new User('+16505551234', Bsuid::from($bsuid)))
        ->receiveWhatsApp('4', from: User::withBsuid($bsuid));

    expect(sentTexts())->toBe(['For how many guests?', 'What time?']);
});

it('keeps waiting when the handler fails, so the retry reaches it', function (): void {
    $this->receiveWhatsApp('book')->receiveWhatsApp('4');

    expect(fn () => $this->receiveWhatsApp('never'))->toThrow(RuntimeException::class, 'The booking system is down.');

    $this->receiveWhatsApp('20:00');

    expect(sentTexts())->toBe(['For how many guests?', 'What time?', 'Booked for 4 at 20:00.']);
});

it('says whether a reply is expected, and stops expecting it', function (): void {
    $say = static fn (TextMessage $message) => WhatsApp::messages()->send(Text::to($message->chat())->body(WhatsApp::isExpecting($message) ? 'waiting' : 'idle'));

    WhatsApp::text('book, then never mind', static function (TextMessage $message) use ($say): void {
        (new BookTable)($message);
        $say($message);
        WhatsApp::stopExpecting($message);
        $say($message);
    });

    $this->receiveWhatsApp('book, then never mind')->receiveWhatsApp('4');

    expect(sentTexts())->toBe(['For how many guests?', 'waiting', 'idle', 'Here is our menu.']);
});

it('refuses expectations it couldn\'t keep', function (Closure $expect, string $message): void {
    WhatsApp::text('try', $expect);

    expect(fn () => $this->receiveWhatsApp('try'))->toThrow(InvalidExpectation::class, $message);
})->with([
    'an unknown handler' => [fn (TextMessage $message) => WhatsApp::expect($message, 'App\WhatsApp\Missing'), 'The handler [App\WhatsApp\Missing] for the expected reply doesn\'t exist.'],
    'an unknown method' => [fn (TextMessage $message) => WhatsApp::expect($message, [BookTable::class, 'missing']), 'BookTable@missing] for the expected reply doesn\'t exist.'],
    'an unknown Class@method' => [fn (TextMessage $message) => WhatsApp::expect($message, BookTable::class.'@missing'), 'BookTable@missing] for the expected reply doesn\'t exist.'],
    'a type that isn\'t a message' => [fn (TextMessage $message) => WhatsApp::expect($message, BookTable::class, only: [Text::class]), 'such as TextMessage::class, not [KeruStudio\WhatsAppCloudApi\Messages\Text].'],
    'no time to wait' => [fn (TextMessage $message) => WhatsApp::expect($message, BookTable::class, ttl: 0), 'A reply must be expected for some time from now.'],
]);

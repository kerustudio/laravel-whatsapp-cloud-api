<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidWebhookConfiguration;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Jobs\HandleWhatsAppUpdate;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\TestCase;
use KeruStudio\WhatsAppCloudApi\Messages\Text;
use KeruStudio\WhatsAppCloudApi\Webhooks\Messages\TextMessage;
use KeruStudio\WhatsAppCloudApi\Webhooks\Templates\TemplateStatusUpdate;

it('answers Meta\'s verification request', function (): void {
    $this->get('/whatsapp/webhook?hub.mode=subscribe&hub.verify_token='.TestCase::VERIFY_TOKEN.'&hub.challenge=1158201444')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertContent('1158201444');
});

it('refuses verification with the wrong token', function (): void {
    $this->get('/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=guess&hub.challenge=1158201444')
        ->assertForbidden();
});

it('says which setting is missing instead of refusing Meta', function (): void {
    config(['whatsapp.webhook.verify_token' => null]);

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=x&hub.challenge=1'))
        ->toThrow(InvalidWebhookConfiguration::class, 'set WHATSAPP_WEBHOOK_VERIFY_TOKEN in your .env file');
});

it('refuses payloads Meta didn\'t sign', function (?string $secret): void {
    Queue::fake();

    postWebhook(webhookFixture('text-4'), $secret)->assertForbidden();

    Queue::assertNothingPushed();
})->with([
    'unsigned' => [null],
    'signed with another secret' => ['another-secret'],
]);

it('accepts payloads signed with a previous secret while it is rotated', function (): void {
    Queue::fake();
    config(['whatsapp.webhook.previous_app_secrets' => ['old-app-secret']]);

    postWebhook(webhookFixture('text-4'), 'old-app-secret')->assertOk();

    Queue::assertPushed(HandleWhatsAppUpdate::class);
});

it('queues each update with the number it came to', function (): void {
    Queue::fake();
    config(['whatsapp.webhook.queue' => ['connection' => 'redis', 'name' => 'whatsapp']]);

    postWebhook(webhookFixture('text-4'))->assertOk()->assertContent('');

    Queue::assertPushedOn('whatsapp', HandleWhatsAppUpdate::class, static fn (HandleWhatsAppUpdate $job): bool => $job->update instanceof TextMessage
        && $job->phoneNumberId === '106540352242922'
        && $job->connection === 'redis');
});

it('queues account events without a number', function (): void {
    Queue::fake();

    postWebhook(webhookFixture('message-template-status-update'))->assertOk();

    Queue::assertPushed(HandleWhatsAppUpdate::class, static fn (HandleWhatsAppUpdate $job): bool => $job->update instanceof TemplateStatusUpdate
        && $job->phoneNumberId === null);
});

it('handles an update Meta sends twice only once', function (): void {
    Queue::fake();

    postWebhook(webhookFixture('text-4'))->assertOk();
    postWebhook(webhookFixture('text-4'))->assertOk();

    Queue::assertPushed(HandleWhatsAppUpdate::class, 1);
});

it('lets Meta retry an update whose handling failed', function (): void {
    WhatsApp::fake();
    $attempts = 0;
    WhatsApp::text('is this still available?', function (TextMessage $message) use (&$attempts): void {
        if (++$attempts === 1) {
            throw new RuntimeException('The database is down.');
        }

        WhatsApp::messages()->send(Text::to($message->chat())->body('Yes, it is.'));
    });

    postWebhook(webhookFixture('text-4'))->assertServerError();
    postWebhook(webhookFixture('text-4'))->assertOk();

    expect($attempts)->toBe(2);
    WhatsApp::assertSentTimes(Text::class, 1);
});

it('refuses payloads that aren\'t JSON objects', function (): void {
    postWebhook('not json')->assertBadRequest();
});

it('registers named routes without CSRF protection for Meta\'s posts', function (): void {
    $receive = Route::getRoutes()->getByName('whatsapp.webhook');

    expect(Route::getRoutes()->getByName('whatsapp.webhook.verify')?->uri())->toBe('whatsapp/webhook')
        ->and($receive?->methods())->toContain('POST')
        ->and($receive?->excludedMiddleware())->toContain(ValidateCsrfToken::class);
});

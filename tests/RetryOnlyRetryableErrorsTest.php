<?php

declare(strict_types=1);

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use KeruStudio\WhatsAppCloudApi\Exceptions\GraphException;
use KeruStudio\WhatsAppCloudApi\Exceptions\MarketingOptedOut;
use KeruStudio\WhatsAppCloudApi\Laravel\Facades\WhatsApp;
use KeruStudio\WhatsAppCloudApi\Laravel\Queue\RetryOnlyRetryableErrors;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications\Guest;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Notifications\QueuedOffer;

function jobThatFails(): object
{
    return new class
    {
        public ?Throwable $failedWith = null;

        public function fail(Throwable $exception): void
        {
            $this->failedWith = $exception;
        }
    };
}

it('fails the job at once on errors no retry can get past', function (): void {
    $job = jobThatFails();
    $optedOut = GraphException::from(['code' => 131050, 'message' => 'Opted out'], 400);

    (new RetryOnlyRetryableErrors)->handle($job, static fn (): never => throw $optedOut);

    expect($job->failedWith)->toBeInstanceOf(MarketingOptedOut::class);
});

it('leaves retryable errors and other exceptions to the queue', function (Throwable $exception): void {
    $job = jobThatFails();

    expect(fn (): mixed => (new RetryOnlyRetryableErrors)->handle($job, static fn (): never => throw $exception))->toThrow($exception::class)
        ->and($job->failedWith)->toBeNull();
})->with([
    'throughput' => [fn (): GraphException => GraphException::from(['code' => 130429, 'message' => 'Throughput'], 400)],
    'a bug' => [fn (): LogicException => new LogicException('A bug.')],
]);

it('passes the job\'s result through', function (): void {
    expect((new RetryOnlyRetryableErrors)->handle(jobThatFails(), static fn (): string => 'sent'))->toBe('sent');
});

it('fails Laravel\'s queued notification job on such errors', function (): void {
    config(['queue.default' => 'sync']);
    WhatsApp::fake()->failNextWith(GraphException::from(['code' => 131050, 'message' => 'Opted out'], 400));
    $failures = [];
    Event::listen(JobFailed::class, static function (JobFailed $event) use (&$failures): void {
        $failures[] = $event->exception;
    });

    (new Guest)->notify(new QueuedOffer);

    expect($failures)->toHaveCount(1)
        ->and($failures[0])->toBeInstanceOf(MarketingOptedOut::class);
    WhatsApp::assertNothingSent();
});

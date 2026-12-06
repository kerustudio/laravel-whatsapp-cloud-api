<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Queue;

use KeruStudio\WhatsAppCloudApi\Exceptions\Retryable;
use KeruStudio\WhatsAppCloudApi\Exceptions\WhatsAppException;

/**
 * Job middleware that fails a job at once on a WhatsApp error no retry can get past, such as
 * a user who stopped marketing messages, instead of spending its remaining tries. Retryable
 * errors, such as rate limits, and every other exception are left to the queue's retries.
 *
 * Add it to a queued notification's `middleware()`, or to any job that sends messages.
 */
final readonly class RetryOnlyRetryableErrors
{
    /**
     * @param  callable(object): mixed  $next
     */
    public function handle(object $job, callable $next): mixed
    {
        try {
            return $next($job);
        } catch (WhatsAppException $exception) {
            if ($exception instanceof Retryable || ! method_exists($job, 'fail')) {
                throw $exception;
            }

            $job->fail($exception);

            return null;
        }
    }
}

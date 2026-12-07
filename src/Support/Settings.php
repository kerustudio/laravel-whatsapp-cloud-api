<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Support;

use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidConnection;
use SensitiveParameter;

/**
 * Reads the settings of a connection or of the partner client, naming the one at fault in
 * any error.
 *
 * @internal
 */
final readonly class Settings
{
    /**
     * @param  array<array-key, mixed>  $settings
     */
    public function __construct(
        #[SensitiveParameter] private array $settings,
        private string $subject,
    ) {}

    public function required(string $key): string
    {
        return $this->optional($key) ?? throw InvalidConnection::missing($this->subject, $key);
    }

    public function optional(string $key): ?string
    {
        $value = $this->settings[$key] ?? null;

        if (is_int($value)) {
            return (string) $value;
        }

        if ($value !== null && ! is_string($value)) {
            throw InvalidConnection::invalid($this->subject, $key, 'a string');
        }

        return $value === null || trim($value) === '' ? null : trim($value);
    }

    public function seconds(string $key): float
    {
        $http = $this->settings['http'] ?? [];

        if (! is_array($http)) {
            throw InvalidConnection::invalid($this->subject, 'http', 'an array');
        }

        $value = $http[$key] ?? null;

        if ((! is_int($value) && ! is_float($value)) || $value <= 0) {
            throw InvalidConnection::invalid($this->subject, "http.{$key}", 'a number of seconds above 0');
        }

        return (float) $value;
    }
}

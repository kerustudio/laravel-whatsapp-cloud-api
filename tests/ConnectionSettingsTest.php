<?php

declare(strict_types=1);

use KeruStudio\WhatsAppCloudApi\Laravel\ConnectionSettings;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidConnection;

function connectionSettings(array $overrides = []): array
{
    return [
        'access_token' => 'token',
        'phone_number_id' => '106540352242922',
        'api_version' => 'v27.0',
        'http' => ['timeout' => 30, 'connect_timeout' => 10],
        ...$overrides,
    ];
}

it('reads a connection\'s settings', function (): void {
    $settings = ConnectionSettings::from(connectionSettings(['business_account_id' => ' 102290129340398 ', 'app_id' => '']), 'main');

    expect($settings)
        ->accessToken->toBe('token')
        ->phoneNumberId->toBe('106540352242922')
        ->businessAccountId->toBe('102290129340398')
        ->appId->toBeNull()
        ->apiVersion->toBe('v27.0')
        ->timeout->toBe(30.0)
        ->connectTimeout->toBe(10.0);
});

it('reads IDs written as numbers', function (): void {
    expect(ConnectionSettings::from(connectionSettings(['phone_number_id' => 106540352242922]), 'main')->phoneNumberId)
        ->toBe('106540352242922');
});

it('refuses settings it can\'t use', function (array $overrides, string $message): void {
    expect(fn (): ConnectionSettings => ConnectionSettings::from(connectionSettings($overrides), 'main'))
        ->toThrow(InvalidConnection::class, $message);
})->with([
    'a blank token' => [['access_token' => '  '], 'has no access_token'],
    'an array as an ID' => [['phone_number_id' => ['106540352242922']], 'phone_number_id must be a string'],
    'a negative timeout' => [['http' => ['timeout' => -1, 'connect_timeout' => 10]], 'http.timeout must be a number of seconds above 0'],
    'a missing connect timeout' => [['http' => ['timeout' => 30]], 'http.connect_timeout must be a number of seconds above 0'],
    'http as a string' => [['http' => 'fast'], 'http must be an array'],
]);

it('keeps the token out of stack traces', function (): void {
    $parameter = (new ReflectionMethod(ConnectionSettings::class, '__construct'))->getParameters()[0];

    expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
});

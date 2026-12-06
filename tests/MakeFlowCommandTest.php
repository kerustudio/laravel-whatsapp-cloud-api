<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

afterEach(function (): void {
    File::deleteDirectory(app_path('WhatsApp'));
});

it('creates a flow endpoint class in app/WhatsApp/Flows', function (): void {
    $this->artisan('make:whatsapp-flow', ['name' => 'BookingFlow'])->assertSuccessful();

    $path = app_path('WhatsApp/Flows/BookingFlow.php');
    $class = File::get($path);

    expect($class)
        ->toContain('namespace App\WhatsApp\Flows;')
        ->toContain('final class BookingFlow')
        ->toContain('public function init(DecryptedRequest $flow): FlowResponse')
        ->toContain('public function dataExchange(string $screen, array $data): FlowResponse');

    exec('php -l '.escapeshellarg($path), $output, $exitCode);
    expect($exitCode)->toBe(0);
});

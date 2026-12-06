<?php

declare(strict_types=1);

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\FlowsCryptoMissing;
use KeruStudio\WhatsAppCloudApi\Laravel\Exceptions\InvalidFlowEndpoint;
use KeruStudio\WhatsAppCloudApi\Laravel\Flows\FlowsCrypto;
use KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Flows\BookingFlow;
use KeruStudio\WhatsAppFlowsCrypto\Laravel\Http\Middleware\HandleFlowRequest;

it('answers the flow\'s first request with its first screen', function (): void {
    config(['app.name' => 'Kololo']);

    $this->flow()->init(flowToken: 'T-1')->post('/flows/booking')
        ->assertFlowScreen('BOOKING')
        ->assertFlowData('branch', 'Kololo')
        ->assertFlowData('flow_token', 'T-1');
});

it('passes the screen, data and flow token to dataExchange()', function (): void {
    $this->flow()->dataExchange('BOOKING', ['time' => '19:00'], flowToken: 'T-1')->post('/flows/booking')
        ->assertFlowScreen('CONFIRM')
        ->assertFlowData('time', '19:00')
        ->assertFlowData('flow_token', 'T-1');

    $this->flow()->dataExchange('CONFIRM', flowToken: 'T-1')->post('/flows/booking')
        ->assertFlowScreen('SUCCESS')
        ->assertFlowJson(['screen' => 'SUCCESS', 'data' => ['extension_message_response' => ['params' => ['flow_token' => 'T-1', 'booking' => 'B-1']]]]);
});

it('leaves pings to the flows crypto middleware', function (): void {
    $this->flow()->ping()->post('/flows/booking')
        ->assertFlowJson(['data' => ['status' => 'active']]);
});

it('renders an expired flow token as WhatsApp expects', function (): void {
    $this->flow()->init(flowToken: 'expired')->post('/flows/booking')
        ->assertFlowStatus(427);
});

it('explains a request the endpoint has no method for', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->flow()->back('BOOKING')->post('/flows/booking'))
        ->toThrow(InvalidFlowEndpoint::class, 'received a BACK request, so it needs a back() method returning a FlowResponse.');
});

it('explains an endpoint that returns something else', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->flow()->init()->post('/flows/broken'))
        ->toThrow(InvalidFlowEndpoint::class, 'BrokenFlow::init() must return a FlowResponse, such as FlowResponse::screen(), not array.');
});

it('refuses endpoint classes that don\'t exist', function (): void {
    expect(fn () => Route::whatsappFlow('flows/missing', 'App\WhatsApp\Flows\MissingFlow'))
        ->toThrow(InvalidFlowEndpoint::class, 'The flow endpoint [App\WhatsApp\Flows\MissingFlow] doesn\'t exist.');
});

it('registers a named, encrypted route without CSRF protection', function (): void {
    $route = Route::getRoutes()->getByName('flows.booking');

    expect($route?->uri())->toBe('flows/booking')
        ->and($route?->methods())->toBe(['POST'])
        ->and($route?->gatherMiddleware())->toContain(HandleFlowRequest::class)
        ->and($route?->excludedMiddleware())->toContain(ValidateCsrfToken::class);
});

it('names the package to install when flow endpoints are used without it', function (): void {
    $application = Mockery::mock(Application::class);
    $application->allows('getProviders')->andReturn([]);
    app()->instance(FlowsCrypto::class, new FlowsCrypto($application));

    expect(fn () => Route::whatsappFlow('flows/booking', BookingFlow::class))
        ->toThrow(FlowsCryptoMissing::class, 'composer require kerustudio/laravel-whatsapp-flows-crypto')
        ->and(fn () => $this->artisan('make:whatsapp-flow', ['name' => 'BookingFlow'])->run())
        ->toThrow(FlowsCryptoMissing::class);
});

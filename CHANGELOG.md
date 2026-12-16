# Changelog

All notable changes to `kerustudio/laravel-whatsapp-cloud-api` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased](https://github.com/kerustudio/laravel-whatsapp-cloud-api/compare/v0.1.0...HEAD)

## [v0.1.0](https://github.com/kerustudio/laravel-whatsapp-cloud-api/releases/tag/v0.1.0) - 2026-12-16

### Added

- Named connections in `config/whatsapp.php`, one per business phone number, with shared app ID, Graph API version and HTTP timeouts that any connection can override.
- The `WhatsApp` facade and `WhatsAppManager`: `connection()`, `build()` for numbers kept outside the config, `setDefaultConnection()` and `purge()`.
- `ClientContract` and every resource contract bound to the default connection.
- Requests sent through Laravel's HTTP client stack, so `Http::fake()`, `Http::preventStrayRequests()` and global HTTP middleware apply.
- `WhatsApp::fake()`, faking every connection and built client, with the core's assertions on the facade.
- `Route::whatsappWebhook()`: answers Meta's verification request, checks signatures (with secret rotation) and queues a job for each update, skipping duplicates for 7 days.
- `routes/whatsapp.php` routing: `WhatsApp::text()`, `matches()`, `button()`, `listReply()`, `flow()`, `on()` with any core filter, and `fallback()`, narrowed with `direct()`, `inGroup()`, `from()` and `when()`; handlers resolved through the container.
- Replies from the number an update came to, with `WhatsApp::resolvePhoneNumberUsing()` for numbers kept outside the config and `WhatsApp::within()` for your own code.
- Every update fired as a Laravel event.
- The `whatsapp` notification channel: `toWhatsApp()` returns any message, `routeNotificationForWhatsApp()` gives the recipient, `toWhatsAppTemplate()` takes over once the 24-hour window has closed, and `whatsAppConnection()` chooses the sending number.
- `RetryOnlyRetryableErrors` job middleware, failing queued notifications and jobs at once on WhatsApp errors no retry can get past.
- Flow endpoints with `Route::whatsappFlow()` and `php artisan make:whatsapp-flow`: a class answers each flow's `init()`, `dataExchange()` and `back()` requests, encrypted by the suggested `kerustudio/laravel-whatsapp-flows-crypto`.
- Conversations: `WhatsApp::ask()` and `expect()` send a user's next message to a handler, with data, message types and a time limit; routes marked `interruptsConversations()` end them.
- `InteractsWithWhatsApp` test helpers: `receiveWhatsApp()` and the signed `receiveWhatsAppWebhook()`, with `WebhookPayload` for Meta-shaped payloads.
- `php artisan whatsapp:check`, also showing display names in review and where each number's webhooks go, `whatsapp:subscribe` to point a business account's or phone number's webhooks at the webhook route, and `make:whatsapp-handler`.
- `WhatsApp::call()` routing for call events, answered through the number that was called.
- Marketing notifications through the Marketing Messages API, with `whatsAppMarketing()`.
- `WhatsApp::partner()` and `PartnerClientContract`, the partner client for Tech Providers and Solution Partners, configured under `partner` and faked by `WhatsApp::fake()`.
- Every resource of the core client on the facade and in the container: calls, call settings, analytics, Marketing Messages, template groups, QR codes, Official Business Account, compliance information, the business account and welcome sequences.

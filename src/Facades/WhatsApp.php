<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use KeruStudio\WhatsAppCloudApi\Laravel\WhatsAppManager;
use KeruStudio\WhatsAppCloudApi\Testing\ClientFake;

/**
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\ClientContract connection(?string $name = null)
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\PartnerClientContract partner()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\ClientContract build(array<string, mixed> $settings)
 * @method static \KeruStudio\WhatsAppCloudApi\Testing\ClientFake fake()
 * @method static string getDefaultConnection()
 * @method static void setDefaultConnection(string $name)
 * @method static void purge(?string $name = null)
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\ClientContract forPhoneNumber(?string $phoneNumberId)
 * @method static void resolvePhoneNumberUsing(\Closure(string): ?\KeruStudio\WhatsAppCloudApi\Contracts\ClientContract $resolver)
 * @method static mixed within(\KeruStudio\WhatsAppCloudApi\Contracts\ClientContract $client, \Closure $callback)
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\ClientContract current()
 * @method static \KeruStudio\WhatsAppCloudApi\Laravel\Routing\PendingRoute on(\KeruStudio\WhatsAppCloudApi\Routing\Filter $filter, \Closure|string|array{class-string, string} $handler)
 * @method static \KeruStudio\WhatsAppCloudApi\Laravel\Routing\PendingRoute text(string|list<string> $texts, \Closure|string|array{class-string, string} $handler)
 * @method static \KeruStudio\WhatsAppCloudApi\Laravel\Routing\PendingRoute matches(string $pattern, \Closure|string|array{class-string, string} $handler)
 * @method static \KeruStudio\WhatsAppCloudApi\Laravel\Routing\PendingRoute button(string $pattern, \Closure|string|array{class-string, string} $handler)
 * @method static \KeruStudio\WhatsAppCloudApi\Laravel\Routing\PendingRoute listReply(string $pattern, \Closure|string|array{class-string, string} $handler)
 * @method static \KeruStudio\WhatsAppCloudApi\Laravel\Routing\PendingRoute flow(string $tokenPattern, \Closure|string|array{class-string, string} $handler)
 * @method static \KeruStudio\WhatsAppCloudApi\Laravel\Routing\PendingRoute call(class-string<\KeruStudio\WhatsAppCloudApi\Webhooks\Calls\CallEvent>|list<class-string<\KeruStudio\WhatsAppCloudApi\Webhooks\Calls\CallEvent>> $events, \Closure|string|array{class-string, string} $handler)
 * @method static void fallback(\Closure|string|array{class-string, string} $handler)
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\MessagesContract messages()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\MediaContract media()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\GroupsContract groups()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\BlockedUsersContract blockedUsers()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\BusinessUsernamesContract username()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\ContactBookContract contactBook()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\TemplatesContract templates()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\TemplateGroupsContract templateGroups()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\UploadsContract uploads()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\FlowsContract flows()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\PhoneNumberContract phoneNumber()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\BusinessProfileContract businessProfile()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\CommerceSettingsContract commerceSettings()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\CallPermissionsContract callPermissions()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\CallsContract calls()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\CallSettingsContract callSettings()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\PaymentsContract payments()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\PaymentConfigurationsContract paymentConfigurations()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\PhoneNumbersContract phoneNumbers()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\AnalyticsContract analytics()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\MarketingMessagesContract marketingMessages()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\QrCodesContract qrCodes()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\OfficialBusinessAccountContract officialBusinessAccount()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\BusinessComplianceContract complianceInfo()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\BusinessAccountContract businessAccount()
 * @method static \KeruStudio\WhatsAppCloudApi\Contracts\Resources\WelcomeSequencesContract welcomeSequences()
 * @method static string phoneNumberId()
 * @method static \KeruStudio\WhatsAppCloudApi\Testing\ClientFake withMedia(string $mediaId, string $contents, string $mimeType)
 * @method static \KeruStudio\WhatsAppCloudApi\Testing\ClientFake failNextWith(\Throwable $failure)
 * @method static list<\KeruStudio\WhatsAppCloudApi\Messages\Message> sent(?string $class = null, ?\Closure $callback = null)
 * @method static void assertSent(class-string<\KeruStudio\WhatsAppCloudApi\Messages\Message> $class, ?\Closure $callback = null)
 * @method static void assertSentTimes(class-string<\KeruStudio\WhatsAppCloudApi\Messages\Message> $class, int $times)
 * @method static void assertNotSent(class-string<\KeruStudio\WhatsAppCloudApi\Messages\Message> $class, ?\Closure $callback = null)
 * @method static void assertNothingSent()
 * @method static void assertSentTo(\KeruStudio\WhatsAppCloudApi\Identity\Recipient|\KeruStudio\WhatsAppCloudApi\Identity\User|\KeruStudio\WhatsAppCloudApi\Identity\Group|\KeruStudio\WhatsAppCloudApi\Identity\Bsuid|string $recipient, class-string<\KeruStudio\WhatsAppCloudApi\Messages\Message> $class = 'KeruStudio\WhatsAppCloudApi\Messages\Message')
 * @method static void assertMarkedAsRead(string $messageId, ?bool $withTyping = null)
 * @method static void assertBlocked(\KeruStudio\WhatsAppCloudApi\Identity\User|\KeruStudio\WhatsAppCloudApi\Identity\Bsuid|string $user)
 * @method static void assertNotBlocked(\KeruStudio\WhatsAppCloudApi\Identity\User|\KeruStudio\WhatsAppCloudApi\Identity\Bsuid|string $user)
 * @method static void assertUploaded(?\Closure $callback = null)
 *
 * @see WhatsAppManager
 * @see ClientFake
 */
final class WhatsApp extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return WhatsAppManager::class;
    }
}

<?php

declare(strict_types=1);

namespace Pushee\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Pushee\Laravel\PusheeManager;

/**
 * @method static \Pushee\Pushee client(?string $project = null)
 * @method static \Pushee\Pushee project(string $project)
 * @method static array<string, mixed> send(\Pushee\Laravel\PusheeMessage|array<string, mixed> $message, mixed $to = null, ?string $idempotencyKey = null)
 * @method static string identityHash(string|int $externalId, ?string $project = null)
 * @method static list<string> webhookSecrets(?string $project = null)
 * @method static \Pushee\Resources\Notifications notifications()
 * @method static \Pushee\Resources\Templates templates()
 * @method static \Pushee\Resources\Segments segments()
 * @method static \Pushee\Resources\Subscribers subscribers()
 * @method static \Pushee\Resources\Users users()
 * @method static \Pushee\Resources\Events events()
 * @method static \Pushee\Resources\Webhooks webhooks()
 * @method static \Pushee\Resources\Imports imports()
 * @method static \Pushee\Resources\Sms sms()
 * @method static \Pushee\Resources\Emails emails()
 * @method static \Pushee\Resources\EmailContacts emailContacts()
 * @method static \Pushee\Resources\Journeys journeys()
 * @method static \Pushee\Resources\LiveActivities liveActivities()
 * @method static \Pushee\Resources\Media media()
 * @method static \Pushee\Resources\Recurrences recurrences()
 * @method static \Pushee\Resources\InAppMessages inAppMessages()
 * @method static \Pushee\Resources\Inbox inbox()
 * @method static \Pushee\Resources\SubscriberOperations subscriberOperations()
 * @method static \Pushee\Resources\WhatsApp whatsapp()
 * @method static \Pushee\Resources\Attributes attributes()
 * @method static array<string, mixed> ping()
 *
 * @see PusheeManager
 */
class Pushee extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PusheeManager::class;
    }
}

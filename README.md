# Pushee for Laravel

[![CI](https://github.com/pusheedotio/pushee-laravel/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/pusheedotio/pushee-laravel/actions/workflows/ci.yml)

`pushee/laravel` sends Laravel notifications as push notifications through [Pushee](https://pushee.io), the push service. It adds:

- the `pushee` notification channel with a fluent `PusheeMessage` builder for every option of the API,
- routing by external id, subscriber ids, segments or filters, with a configurable fallback,
- idempotency keys derived from the notification id, so a retried queued notification never sends twice,
- `PusheeNotificationSent` / `PusheeNotificationFailed` events (and Laravel's `NotificationFailed`),
- the `Pushee` facade for direct sends and every API resource, with several projects,
- an optional webhook route that verifies `Pushee-Signature` and dispatches Laravel events,
- `Pushee::identityHash()` for identity verification.

Laravel 11, 12 and 13, PHP 8.2+. It is built on the [Pushee PHP SDK](https://pushee.io/docs/sdk-php) (`pushee/pushee-php`) and sends its requests through Laravel's HTTP client, so `Http::fake()` works in your tests.

The full guide is at <https://pushee.io/docs/laravel>.

## Install

```bash
composer require pushee/laravel
php artisan vendor:publish --tag=pushee-config
```

```dotenv
PUSHEE_API_KEY=sk_your_rest_key
```

## Usage

```php
use Illuminate\Notifications\Notification;
use Pushee\Laravel\PusheeMessage;

class OrderShipped extends Notification
{
    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['pushee'];
    }

    public function toPushee(object $notifiable): PusheeMessage
    {
        return PusheeMessage::create('Order shipped', "Order #{$this->order->number} is on its way.")
            ->localized('de', 'Bestellung verschickt')
            ->data(['order_id' => $this->order->id])
            ->url("acme://orders/{$this->order->id}")
            ->action('track', 'Track parcel');
    }
}

$user->notify(new OrderShipped($order));
Notification::route('pushee', 'user-42')->notify(new OrderShipped($order));
```

### Routing

The message's own audience (`toAll()`, `toSegment()`, `toFilters()`, `toExternalIds()`, `toSubscribers()`) wins. Otherwise the notifiable decides:

```php
public function routeNotificationForPushee(Notification $notification): mixed
{
    return $this->uuid;                                     // an external id
    // return ['user-1', 'user-2'];                         // external ids
    // return PusheeRoute::subscribers('01J...', '01J...'); // subscriber ids
    // return PusheeRoute::segment('01J...');               // a saved segment
    // return null;                                         // nothing is sent
}
```

Without that method the model key is sent as external id (`routing.fallback` in `config/pushee.php`: `key`, an attribute name, or `null` to send nothing).

### Message builder

| Method | API field |
| --- | --- |
| `title()`, `body()` | `title`, `body` |
| `localized($lang, $title, $body)` / `localized([...])` | `localized` |
| `template($id)` | `template_id` |
| `image($url)` (upload your own image with `Pushee::media()->upload()`, see [Facade](#facade)) | `image_url` |
| `data([...])`, `with($key, $value)` | `data` |
| `url($link)` (opened by the Pushee SDKs on a tap); `url($link, key: 'deep_link')` puts it into `data` instead | `launch_url` |
| `action($id, $title)`, `actions([...])` | `actions` |
| `collapseId()`, `threadId()`, `interruptionLevel()`, `timeSensitive()`, `androidChannel()` | presentation fields |
| `sendAt()`, `sendAtLocalTime($time, $date)`, `sendNow()` | `schedule` |
| `throttle()`, `ignoreFrequencyCap()` | `throttle_per_minute`, `ignore_frequency_cap` |
| `abTest($variants, $settings)` | `variants`, `ab_test` |
| `toAll()`, `toSegment()`, `toFilters()`, `toExternalIds()`, `toSubscribers()`, `to(PusheeRoute)` | audience |
| `extra([...])` | any other field |
| `idempotencyKey($key)` | overrides the derived key |
| `project($name)` | another project of `config/pushee.php` |

The Pushee API has no sound, badge, TTL or priority fields; neither does the builder.

### Idempotency

Each send carries `Idempotency-Key: laravel:{notification id}:{recipient hash}`. Laravel keeps the notification id across queue retries, so Pushee answers a retried attempt with the original notification instead of pushing again. Keep `toPushee()` deterministic (no `now()` in the text): a retry with a different body under the same key is refused with a `422`.

### Events

| Event | When |
| --- | --- |
| `Pushee\Laravel\Events\PusheeNotificationSent` | Pushee accepted the push (`response` is the created notification) |
| `Pushee\Laravel\Events\PusheeNotificationFailed` | Pushee refused it or was unreachable (`exception`) |
| `Illuminate\Notifications\Events\NotificationFailed` | the same failure, channel `pushee`, `data['exception']` |

Failures are rethrown afterwards (so queued notifications retry) unless `throw_on_failure` is `false`.

### Facade

```php
use Illuminate\Support\Facades\Storage;
use Pushee\Laravel\Facades\Pushee;

Pushee::send(PusheeMessage::create('Maintenance tonight')->toAll());
Pushee::send(PusheeMessage::create('Welcome!'), to: 'user-42', idempotencyKey: 'welcome-user-42');
Pushee::notifications()->list(['status' => 'sent']);
Pushee::project('marketing')->segments->list();
Pushee::identityHash($user->uuid); // needs PUSHEE_IDENTITY_SECRET

// An image of your own: upload it, then use the URL (JPEG, PNG, GIF or WebP, at most 5 MiB).
$url = Pushee::media()->upload(Storage::get('promo/hero.png'));
Pushee::send(PusheeMessage::create('New arrivals')->image($url)->toSegment('01JSEGMENT...'));
```

Every resource of the [PHP SDK](https://pushee.io/docs/sdk-php) is there: `notifications()`, `media()`, `recurrences()`, `inAppMessages()`, `inbox()`, `templates()`, `segments()`, `subscribers()`, `subscriberOperations()`, `users()`, `attributes()`, `events()`, `webhooks()`, `imports()`, `sms()`, `whatsapp()`, `emails()`, `emailContacts()`, `journeys()` and `liveActivities()`.

### Webhooks

```dotenv
PUSHEE_WEBHOOK_PATH=pushee/webhook
PUSHEE_WEBHOOK_SECRET=whsec_...          # comma separated for several endpoints
```

`POST /pushee/webhook` verifies the signature (400 when it does not match), skips event ids it has handled in the last two days, and dispatches `Pushee\Laravel\Events\PusheeWebhookReceived` plus the string event `pushee.{type}` (for example `pushee.notification.sent`). For your own route use the `pushee.signature` middleware (`pushee.signature:marketing` for another project).

## Configuration

`config/pushee.php`:

| Key | Default | Meaning |
| --- | --- | --- |
| `default` | `PUSHEE_PROJECT` or `default` | The project used when none is named |
| `projects.*.api_key` | `PUSHEE_API_KEY` | REST key |
| `projects.*.identity_secret` | `PUSHEE_IDENTITY_SECRET` | For `identityHash()` |
| `projects.*.webhook_secret` | `PUSHEE_WEBHOOK_SECRET` | Webhook signing secret(s) |
| `timeout`, `max_retries`, `max_retry_delay` | `30`, `2`, `60` | HTTP behaviour |
| `routing.fallback` | `key` | Route when the notifiable has none |
| `throw_on_failure` | `true` | Rethrow after the failure events |
| `webhooks.path`, `.project`, `.tolerance`, `.deduplicate_for`, `.middleware` | `null`, `null`, `300`, `172800`, `[]` | Webhook route |

## Testing

```bash
composer install
composer test          # Orchestra Testbench + Http::fake, current Laravel
composer test:matrix   # Laravel 11, 12 and 13, each in a throwaway copy (needs network)
composer analyse       # PHPStan level 8
```

There is no CI for this package; run `composer test:matrix` before a release. Laravel 11 is past its security support and every 11.x release has open Composer security advisories; the matrix allows them in its throwaway copy only to run the tests.

## License

MIT

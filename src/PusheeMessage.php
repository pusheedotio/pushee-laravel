<?php

declare(strict_types=1);

namespace Pushee\Laravel;

use Illuminate\Contracts\Support\Arrayable;

/**
 * A push notification, built fluently in `toPushee()`:
 *
 * ```php
 * return PusheeMessage::create('Order shipped', "Order #{$this->order->id} is on its way.")
 *     ->localized('de', 'Bestellung verschickt', "Bestellung #{$this->order->id} ist unterwegs.")
 *     ->data(['order_id' => $this->order->id])
 *     ->url("acme://orders/{$this->order->id}")
 *     ->action('track', 'Track');
 * ```
 *
 * Every field maps 1:1 to POST /api/v1/notifications (docs/api.md). Without an audience method
 * (`toAll()`, `toSegment()`, ...) the notifiable's route decides who gets it.
 *
 * @implements Arrayable<string, mixed>
 */
final class PusheeMessage implements Arrayable
{
    /** The targeting fields: a message sends to exactly one of them. */
    public const TARGETING = ['all', 'subscriber_ids', 'external_ids', 'segment_id', 'filters'];

    /** @var array<string, mixed> */
    private array $payload = [];

    private ?string $idempotencyKey = null;

    private ?string $project = null;

    public function __construct(?string $title = null, ?string $body = null)
    {
        if ($title !== null) {
            $this->title($title);
        }

        if ($body !== null) {
            $this->body($body);
        }
    }

    public static function create(?string $title = null, ?string $body = null): self
    {
        return new self($title, $body);
    }

    /**
     * A message from the raw API fields (what `toPushee()` may also return as an array).
     *
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return (new self)->extra($payload);
    }

    // Content ---------------------------------------------------------------------------------

    public function title(string $title): self
    {
        return $this->set('title', $title);
    }

    public function body(?string $body): self
    {
        return $this->set('body', $body);
    }

    /**
     * A language variant (`de`, `de-AT`): `localized('de', 'Hallo', 'Text')`, or all at once:
     * `localized(['de' => ['title' => 'Hallo'], 'fr' => ['title' => 'Salut']])`.
     *
     * @param  string|array<string, array{title?: string, body?: string|null}>  $language
     */
    public function localized(string|array $language, ?string $title = null, ?string $body = null): self
    {
        if (is_array($language)) {
            foreach ($language as $code => $variant) {
                $this->localized((string) $code, $variant['title'] ?? null, $variant['body'] ?? null);
            }

            return $this;
        }

        $variant = array_filter(['title' => $title, 'body' => $body], static fn (?string $value): bool => $value !== null);

        if ($variant === []) {
            throw new \InvalidArgumentException("The [{$language}] variant needs a title or a body.");
        }

        $this->payload['localized'][$language] = $variant;

        return $this;
    }

    /**
     * Fills every content field this message does not set from a template of the project.
     */
    public function template(string $templateId): self
    {
        return $this->set('template_id', $templateId);
    }

    /**
     * An `https` image URL; the device downloads it. To send an image of your own, upload it first:
     * `->image(Pushee::media()->upload($contents))` (JPEG, PNG, GIF or WebP, at most 5 MiB).
     */
    public function image(?string $url): self
    {
        return $this->set('image_url', $url);
    }

    /**
     * Custom key/value data for the app (flat; values become strings). Merged with earlier calls.
     *
     * @param  array<string, scalar|null>  $data
     */
    public function data(array $data): self
    {
        $this->payload['data'] = array_merge($this->payload['data'] ?? [], $data);

        return $this;
    }

    /**
     * @param  scalar|null  $value
     */
    public function with(string $key, mixed $value): self
    {
        return $this->data([$key => $value]);
    }

    /**
     * The launch URL (`launch_url`): the link or deep link the Pushee SDKs open when the notification is tapped.
     * Pass `$key` to put the link into `data` under that key instead (your app opens it), as 1.0 did by default.
     */
    public function url(string $url, ?string $key = null): self
    {
        if ($key !== null) {
            return $this->with($key, $url);
        }
        $this->payload['launch_url'] = $url;

        return $this;
    }

    /**
     * Adds an action button (at most 3); `$id` comes back as the click event's `action`.
     */
    public function action(string $id, string $title): self
    {
        $this->payload['actions'][] = ['id' => $id, 'title' => $title];

        return $this;
    }

    /**
     * @param  array<int, array{id: string, title: string}>  $actions
     */
    public function actions(array $actions): self
    {
        return $this->set('actions', array_values($actions));
    }

    // Presentation ------------------------------------------------------------------------------

    /**
     * A newer push with the same id replaces the older one on the device.
     */
    public function collapseId(?string $id): self
    {
        return $this->set('collapse_id', $id);
    }

    /**
     * iOS: groups notifications in Notification Center.
     */
    public function threadId(?string $id): self
    {
        return $this->set('thread_id', $id);
    }

    /**
     * iOS 15+: `passive`, `active` or `time-sensitive`.
     */
    public function interruptionLevel(?string $level): self
    {
        return $this->set('ios_interruption_level', $level);
    }

    public function timeSensitive(): self
    {
        return $this->interruptionLevel('time-sensitive');
    }

    /**
     * Android: the notification channel (the app must create it).
     */
    public function androidChannel(?string $channelId): self
    {
        return $this->set('android_channel_id', $channelId);
    }

    // Audience ----------------------------------------------------------------------------------

    public function toAll(): self
    {
        return $this->target(['all' => true]);
    }

    public function toSegment(string $segmentId): self
    {
        return $this->target(['segment_id' => $segmentId]);
    }

    /**
     * @param  array<string, mixed>  $definition  `['match' => 'all', 'rules' => [...]]`
     */
    public function toFilters(array $definition): self
    {
        return $this->target(['filters' => $definition]);
    }

    /**
     * @param  list<string|int>|string|int  $externalIds
     */
    public function toExternalIds(array|string|int $externalIds): self
    {
        return $this->target(PusheeRoute::externalIds(...(array) $externalIds)->toArray());
    }

    /**
     * @param  list<string>|string  $subscriberIds
     */
    public function toSubscribers(array|string $subscriberIds): self
    {
        return $this->target(PusheeRoute::subscribers(...(array) $subscriberIds)->toArray());
    }

    public function to(PusheeRoute $route): self
    {
        return $this->target($route->toArray());
    }

    // Delivery ----------------------------------------------------------------------------------

    /**
     * Sends once at this instant (60 seconds to 30 days ahead). A string must carry a UTC offset.
     */
    public function sendAt(\DateTimeInterface|string $at): self
    {
        $at = $at instanceof \DateTimeInterface ? $at->format(\DateTimeInterface::ATOM) : $at;

        return $this->set('schedule', ['mode' => 'at', 'at' => $at]);
    }

    /**
     * Sends at `HH:MM` in each subscriber's own timezone, on `$date` (`YYYY-MM-DD`) or the next occurrence.
     */
    public function sendAtLocalTime(string $time, \DateTimeInterface|string|null $date = null): self
    {
        $schedule = ['mode' => 'local', 'time' => $time];

        if ($date !== null) {
            $schedule['date'] = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date;
        }

        return $this->set('schedule', $schedule);
    }

    public function sendNow(): self
    {
        unset($this->payload['schedule']);

        return $this;
    }

    /**
     * At most this many deliveries a minute for this notification; 0 sends without throttle.
     */
    public function throttle(int $perMinute): self
    {
        return $this->set('throttle_per_minute', $perMinute);
    }

    /**
     * Not limited or counted by the project's frequency cap (transactional pushes).
     */
    public function ignoreFrequencyCap(bool $ignore = true): self
    {
        return $this->set('ignore_frequency_cap', $ignore);
    }

    /**
     * An A/B test: 2 to 10 variants (each may set `title`, `body`, `image_url`, `data`, `actions`,
     * `localized`, `weight`) and the test settings (`mode` `split` or `winner`, `metric`,
     * `test_percent`, `wait_minutes`).
     *
     * @param  array<int, array<string, mixed>>  $variants
     * @param  array<string, mixed>  $settings
     */
    public function abTest(array $variants, array $settings = ['mode' => 'split']): self
    {
        $this->payload['variants'] = array_values(array_map(static fn (array $variant): array|\stdClass => $variant === [] ? new \stdClass : $variant, $variants));
        $this->payload['ab_test'] = $settings;

        return $this;
    }

    // Channel options ---------------------------------------------------------------------------

    /**
     * Overrides the key the channel derives from the notification id.
     */
    public function idempotencyKey(string $key): self
    {
        $this->idempotencyKey = $key;

        return $this;
    }

    /**
     * Sends with another project of config/pushee.php.
     */
    public function project(string $project): self
    {
        $this->project = $project;

        return $this;
    }

    /**
     * Raw API fields, for anything this class has no method for yet.
     *
     * @param  array<string, mixed>  $fields
     */
    public function extra(array $fields): self
    {
        foreach ($fields as $key => $value) {
            $this->payload[(string) $key] = $value;
        }

        return $this;
    }

    // Reading -----------------------------------------------------------------------------------

    public function hasAudience(): bool
    {
        foreach (self::TARGETING as $field) {
            if (isset($this->payload[$field]) && $this->payload[$field] !== false) {
                return true;
            }
        }

        return false;
    }

    public function getIdempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    public function getProject(): ?string
    {
        return $this->project;
    }

    /**
     * @return array<string, mixed> the request body
     */
    public function toArray(): array
    {
        $payload = $this->payload;

        if (isset($payload['data']) && $payload['data'] === []) {
            unset($payload['data']);
        }

        return $payload;
    }

    private function set(string $field, mixed $value): self
    {
        $this->payload[$field] = $value;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $targeting
     */
    private function target(array $targeting): self
    {
        foreach (self::TARGETING as $field) {
            unset($this->payload[$field]);
        }

        return $this->extra($targeting);
    }
}

<?php

declare(strict_types=1);

namespace Pushee\Laravel;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Notification;
use Pushee\Exceptions\PusheeException;
use Pushee\Laravel\Events\PusheeNotificationFailed;
use Pushee\Laravel\Events\PusheeNotificationSent;

/**
 * The `pushee` notification channel: `via()` returns `'pushee'` (or this class) and the notification
 * has a `toPushee($notifiable)` method that returns a PusheeMessage (or the raw API fields, or null to
 * send nothing).
 *
 * Who gets it: the message's own audience if it names one, else `routeNotificationForPushee()` of
 * the notifiable (or `Notification::route('pushee', ...)`), else the fallback of config/pushee.php
 * (the model key as external id). Nobody: nothing is sent.
 *
 * Every send carries an idempotency key derived from the notification id and the recipient, so a
 * retried queued notification, or the SDK's own retry, never sends the push twice.
 */
class PusheeChannel
{
    public function __construct(
        private readonly PusheeManager $pushee,
        private readonly Dispatcher $events,
        private readonly Repository $config,
    ) {}

    /**
     * @return array<string, mixed>|null the created notification, null when nothing was sent
     */
    public function send(mixed $notifiable, Notification $notification): ?array
    {
        if (! method_exists($notification, 'toPushee')) {
            throw new \LogicException($notification::class.' uses the pushee channel but has no toPushee($notifiable) method.');
        }

        $message = $notification->toPushee($notifiable);

        if ($message === null) {
            return null;
        }

        if (is_array($message)) {
            $message = PusheeMessage::fromArray($message);
        }

        if (! $message instanceof PusheeMessage) {
            throw new \LogicException($notification::class.'::toPushee() must return a PusheeMessage, an array or null.');
        }

        if (! $message->hasAudience()) {
            $route = $this->route($notifiable, $notification);

            if ($route === null) {
                return null;
            }

            $message = (clone $message)->to($route);
        }

        $payload = $message->toArray();

        try {
            $response = $this->pushee->client($message->getProject())->notifications->create(
                $payload,
                $message->getIdempotencyKey() ?? $this->idempotencyKey($notifiable, $notification, $payload),
            );
        } catch (PusheeException $e) {
            $this->events->dispatch(new PusheeNotificationFailed($notifiable, $notification, $e));
            $this->events->dispatch(new NotificationFailed($notifiable, $notification, 'pushee', ['exception' => $e]));

            if ($this->config->get('pushee.throw_on_failure', true)) {
                throw $e;
            }

            return null;
        }

        $this->events->dispatch(new PusheeNotificationSent($notifiable, $notification, $response));

        return $response;
    }

    private function route(mixed $notifiable, Notification $notification): ?PusheeRoute
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return PusheeRoute::from($notifiable->routeNotificationFor('pushee'));
        }

        if (is_object($notifiable) && method_exists($notifiable, 'routeNotificationForPushee')) {
            return PusheeRoute::from($notifiable->routeNotificationForPushee($notification));
        }

        return $this->fallbackRoute($notifiable);
    }

    private function fallbackRoute(mixed $notifiable): ?PusheeRoute
    {
        $fallback = $this->config->get('pushee.routing.fallback', 'key');

        if (! is_string($fallback) || $fallback === '' || ! is_object($notifiable)) {
            return null;
        }

        $value = match (true) {
            $fallback === 'key' && $notifiable instanceof Model => $notifiable->getKey(),
            $fallback === 'key' && method_exists($notifiable, 'getKey') => $notifiable->getKey(),
            $fallback === 'key' => null,
            $notifiable instanceof Model => $notifiable->getAttribute($fallback),
            default => $notifiable->{$fallback} ?? null,
        };

        return is_scalar($value) || $value instanceof \Stringable ? PusheeRoute::from((string) $value) : null;
    }

    /**
     * Stable across retries of the same notification to the same recipient, different for every
     * other recipient of it. Null (the SDK makes a random key) when the notification has no id,
     * which only happens when the channel is called directly.
     *
     * @param  array<string, mixed>  $payload
     */
    private function idempotencyKey(mixed $notifiable, Notification $notification, array $payload): ?string
    {
        // Laravel declares the id a string, but it stays null until the notification is sent.
        if (blank($notification->id)) {
            return null;
        }

        $recipient = [
            is_object($notifiable) ? $notifiable::class : gettype($notifiable),
            $notifiable instanceof Model ? $notifiable->getKey() : null,
            array_intersect_key($payload, array_flip(PusheeMessage::TARGETING)),
        ];

        return 'laravel:'.$notification->id.':'.substr(hash('sha256', serialize($recipient)), 0, 16);
    }
}

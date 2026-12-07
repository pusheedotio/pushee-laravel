<?php

declare(strict_types=1);

namespace Pushee\Laravel\Events;

use Illuminate\Notifications\Notification;

/**
 * Pushee accepted a notification sent through the `pushee` channel. `response` is the created
 * notification (`id`, `status`, ...); keep its id to look up the delivery numbers later.
 */
final class PusheeNotificationSent
{
    /**
     * @param  array<string, mixed>  $response
     */
    public function __construct(
        public readonly mixed $notifiable,
        public readonly Notification $notification,
        public readonly array $response,
    ) {}
}

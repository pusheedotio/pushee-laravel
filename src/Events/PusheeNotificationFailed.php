<?php

declare(strict_types=1);

namespace Pushee\Laravel\Events;

use Illuminate\Notifications\Notification;

/**
 * Pushee refused a notification or could not be reached. Laravel's NotificationFailed is
 * dispatched as well (channel `pushee`, `data['exception']`).
 */
final class PusheeNotificationFailed
{
    public function __construct(
        public readonly mixed $notifiable,
        public readonly Notification $notification,
        public readonly \Throwable $exception,
    ) {}
}

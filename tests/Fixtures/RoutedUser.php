<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests\Fixtures;

use Illuminate\Notifications\Notification;

class RoutedUser extends User
{
    /** @var \Closure(Notification): mixed */
    public static ?\Closure $route = null;

    public function routeNotificationForPushee(Notification $notification): mixed
    {
        return (static::$route)($notification);
    }
}

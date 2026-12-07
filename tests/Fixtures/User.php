<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

/**
 * A notifiable model without a table and without routeNotificationForPushee(): the fallback route applies.
 */
class User extends Model
{
    use Notifiable;

    protected $guarded = [];

    public $timestamps = false;
}

<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests\Fixtures;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Pushee\Laravel\PusheeMessage;

class QueuedOrderShipped extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['pushee'];
    }

    public function toPushee(mixed $notifiable): PusheeMessage
    {
        return PusheeMessage::create('Order shipped');
    }
}

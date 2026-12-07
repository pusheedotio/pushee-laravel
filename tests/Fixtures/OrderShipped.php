<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests\Fixtures;

use Illuminate\Notifications\Notification;
use Pushee\Laravel\PusheeMessage;

class OrderShipped extends Notification
{
    /**
     * @param  \Closure(mixed): (PusheeMessage|array<string, mixed>|null)|null  $build
     */
    public function __construct(public ?\Closure $build = null, public string|array $channel = 'pushee') {}

    /**
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return (array) $this->channel;
    }

    public function toPushee(mixed $notifiable): PusheeMessage|array|null
    {
        if ($this->build !== null) {
            return ($this->build)($notifiable);
        }

        return PusheeMessage::create('Order shipped', 'Order #1042 is on its way.')
            ->data(['order_id' => 1042]);
    }
}

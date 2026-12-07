<?php

declare(strict_types=1);

namespace Pushee\Laravel\Events;

/**
 * A verified webhook event: `type` (`notification.sent`, `subscriber.created`, ...) and the whole
 * event (`id`, `type`, `created_at`, `project_id`, `data`). It is also dispatched as the string
 * event `pushee.{type}` with the event array as payload.
 */
final class PusheeWebhookReceived
{
    public readonly string $type;

    public readonly string $id;

    /** @var array<string, mixed> */
    public readonly array $data;

    /**
     * @param  array<string, mixed>  $event
     */
    public function __construct(public readonly array $event)
    {
        $this->type = (string) ($event['type'] ?? '');
        $this->id = (string) ($event['id'] ?? '');
        $this->data = is_array($event['data'] ?? null) ? $event['data'] : [];
    }
}

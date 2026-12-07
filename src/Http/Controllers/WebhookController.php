<?php

declare(strict_types=1);

namespace Pushee\Laravel\Http\Controllers;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pushee\Laravel\Events\PusheeWebhookReceived;

/**
 * Receives verified webhook events (behind VerifyPusheeSignature) and dispatches them as
 * PusheeWebhookReceived and `pushee.{type}`. Answer fast: queue slow work in your listeners
 * (ShouldQueue), Pushee waits 10 seconds at most.
 */
class WebhookController
{
    public function __invoke(Request $request, Dispatcher $events, Cache $cache, Repository $config): Response
    {
        /** @var array<string, mixed> $event */
        $event = $request->attributes->get('pushee_event', []);
        $ttl = (int) $config->get('pushee.webhooks.deduplicate_for', 0);
        $key = 'pushee:webhook:'.($event['id'] ?? '');

        // Delivery is at least once: an id seen before was handled already. It is remembered only
        // after the listeners succeeded, so a failed attempt is handled again on Pushee's retry.
        if ($ttl > 0 && $cache->has($key)) {
            return new Response('', 204);
        }

        $events->dispatch(new PusheeWebhookReceived($event));
        $events->dispatch('pushee.'.$event['type'], [$event]);

        if ($ttl > 0) {
            $cache->put($key, true, $ttl);
        }

        return new Response('', 204);
    }
}

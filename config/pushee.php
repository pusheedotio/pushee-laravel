<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default project
    |--------------------------------------------------------------------------
    |
    | A REST key belongs to one Pushee project. Most apps have one; list more
    | under "projects" and pick one per message with ->project('name') or
    | Pushee::project('name').
    |
    */

    'default' => env('PUSHEE_PROJECT', 'default'),

    'projects' => [
        'default' => [
            // The REST key (sk_...). A server secret: never expose it to the browser or an app.
            'api_key' => env('PUSHEE_API_KEY'),

            // For identity verification: Pushee::identityHash($externalId). Project page, "Identity verification".
            'identity_secret' => env('PUSHEE_IDENTITY_SECRET'),

            // The signing secret(s) of your webhook endpoint(s) (whsec_...), comma separated when there are several.
            'webhook_secret' => env('PUSHEE_WEBHOOK_SECRET'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP
    |--------------------------------------------------------------------------
    |
    | Requests go through Laravel's HTTP client (so Http::fake() works in your
    | tests). 429s are retried after Retry-After; 5xx and connection errors
    | only when the call is safe to repeat. Sending a notification always is:
    | it carries an idempotency key.
    |
    */

    'timeout' => (float) env('PUSHEE_TIMEOUT', 30),

    'max_retries' => (int) env('PUSHEE_MAX_RETRIES', 2),

    // A Retry-After longer than this (seconds) is not waited for; the call fails with a RateLimitException.
    'max_retry_delay' => (float) env('PUSHEE_MAX_RETRY_DELAY', 60),

    /*
    |--------------------------------------------------------------------------
    | Notification channel
    |--------------------------------------------------------------------------
    |
    | Who receives a notification when the notifiable has no
    | routeNotificationForPushee() method and the message names no audience:
    | "key" sends to the model key as external id, another string reads that
    | attribute (for example "uuid"), null sends nothing.
    |
    */

    'routing' => [
        'fallback' => 'key',
    ],

    // Rethrow API errors after the failure events (so a queued notification is retried; the
    // idempotency key keeps a retry from sending twice). false only reports them.
    'throw_on_failure' => true,

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | Set a path (for example "pushee/webhook") to receive Pushee webhooks at
    | POST /{path}. The signature is verified with the project's
    | webhook_secret and every event is dispatched as
    | Pushee\Laravel\Events\PusheeWebhookReceived and as "pushee.{type}".
    |
    */

    'webhooks' => [
        'path' => env('PUSHEE_WEBHOOK_PATH'),

        // The project whose webhook_secret signs the requests; null is the default project.
        'project' => null,

        // Seconds a signature's timestamp may be away from the clock.
        'tolerance' => 300,

        // Remembers event ids (in the cache) for this many seconds and ignores repeats. 0 turns it off.
        'deduplicate_for' => 172800,

        // Extra middleware for the route. It is outside the "web" group: no session, no CSRF.
        'middleware' => [],
    ],

];

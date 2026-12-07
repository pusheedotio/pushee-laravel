<?php

declare(strict_types=1);

namespace Pushee\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Pushee\Laravel\PusheeManager;
use Pushee\Webhook;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when `Pushee-Signature` matches the raw body with one of the
 * project's webhook secrets (`pushee.signature` or `pushee.signature:<project>`). The decoded event
 * is put on the request as the `pushee_event` attribute.
 */
class VerifyPusheeSignature
{
    public function __construct(private readonly PusheeManager $pushee, private readonly Repository $config) {}

    public function handle(Request $request, Closure $next, ?string $project = null): Response
    {
        $project ??= $this->config->get('pushee.webhooks.project');
        $secrets = $this->pushee->webhookSecrets(is_string($project) && $project !== '' ? $project : null);

        if ($secrets === []) {
            abort(500, 'The Pushee webhook secret is not configured (PUSHEE_WEBHOOK_SECRET).');
        }

        $body = $request->getContent();
        $header = $request->header(Webhook::HEADER);
        $tolerance = (int) $this->config->get('pushee.webhooks.tolerance', Webhook::DEFAULT_TOLERANCE);
        // Laravel's clock, so Carbon::setTestNow() / travelTo() apply.
        $now = Date::now()->getTimestamp();

        foreach ($secrets as $secret) {
            if (Webhook::verify($body, is_string($header) ? $header : null, $secret, $tolerance, $now)) {
                $event = json_decode($body, true);

                if (! is_array($event) || ! is_string($event['type'] ?? null) || ! is_string($event['id'] ?? null)) {
                    abort(400, 'Not a Pushee event.');
                }

                $request->attributes->set('pushee_event', $event);

                return $next($request);
            }
        }

        abort(400, 'Invalid Pushee signature.');
    }
}

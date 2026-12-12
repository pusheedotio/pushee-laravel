<?php

declare(strict_types=1);

namespace Pushee\Laravel;

use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Sleep;
use Pushee\Identity;
use Pushee\Laravel\Http\LaravelHttpClient;
use Pushee\Pushee;
use Pushee\Resources\Attributes;
use Pushee\Resources\EmailContacts;
use Pushee\Resources\Emails;
use Pushee\Resources\Events;
use Pushee\Resources\Imports;
use Pushee\Resources\InAppMessages;
use Pushee\Resources\Inbox;
use Pushee\Resources\Journeys;
use Pushee\Resources\LiveActivities;
use Pushee\Resources\Media;
use Pushee\Resources\Notifications;
use Pushee\Resources\Recurrences;
use Pushee\Resources\Segments;
use Pushee\Resources\Sms;
use Pushee\Resources\SubscriberOperations;
use Pushee\Resources\Subscribers;
use Pushee\Resources\Templates;
use Pushee\Resources\Users;
use Pushee\Resources\Webhooks;
use Pushee\Resources\WhatsApp;

/**
 * Builds one SDK client per configured project and forwards everything else to the default one
 * (what the `Pushee` facade resolves to).
 *
 * @method Notifications notifications()
 * @method Templates templates()
 * @method Segments segments()
 * @method Subscribers subscribers()
 * @method Users users()
 * @method Events events()
 * @method Webhooks webhooks()
 * @method Imports imports()
 * @method Sms sms()
 * @method Emails emails()
 * @method EmailContacts emailContacts()
 * @method Journeys journeys()
 * @method LiveActivities liveActivities()
 * @method Media media()
 * @method Recurrences recurrences()
 * @method InAppMessages inAppMessages()
 * @method Inbox inbox()
 * @method SubscriberOperations subscriberOperations()
 * @method WhatsApp whatsapp()
 * @method Attributes attributes()
 * @method array<string, mixed> ping()
 */
class PusheeManager
{
    /** @var array<string, Pushee> */
    private array $clients = [];

    public function __construct(private readonly Container $app) {}

    /**
     * The SDK client of a project (`null`: the default project).
     */
    public function client(?string $project = null): Pushee
    {
        $project ??= $this->defaultProject();

        return $this->clients[$project] ??= $this->make($project);
    }

    public function project(string $project): Pushee
    {
        return $this->client($project);
    }

    /**
     * Sends a notification directly, outside the notification system. `$to` is any route the
     * channel accepts (a PusheeRoute, an external id, a list of external ids); without it the
     * message must name its audience.
     *
     * @param  PusheeMessage|array<string, mixed>  $message
     * @return array<string, mixed> the notification
     */
    public function send(PusheeMessage|array $message, mixed $to = null, ?string $idempotencyKey = null): array
    {
        $message = is_array($message) ? PusheeMessage::fromArray($message) : $message;

        if ($to !== null) {
            $route = PusheeRoute::from($to) ?? throw new \InvalidArgumentException('The Pushee route is empty.');
            $message = (clone $message)->to($route);
        }

        if (! $message->hasAudience()) {
            throw new \InvalidArgumentException('The message names no audience: pass $to or use toAll(), toSegment(), toExternalIds(), ...');
        }

        return $this->client($message->getProject())->notifications->create($message->toArray(), $idempotencyKey ?? $message->getIdempotencyKey());
    }

    /**
     * The identity hash of an external id (identity verification, docs/sdk-contract.md): hand it
     * to the signed-in user's app, which passes it to the Pushee SDK with the external id.
     */
    public function identityHash(string|int $externalId, ?string $project = null): string
    {
        $secret = $this->projectConfig($project ?? $this->defaultProject())['identity_secret'] ?? null;

        if (! is_string($secret) || $secret === '') {
            throw new \RuntimeException('Set PUSHEE_IDENTITY_SECRET (pushee.projects.*.identity_secret) to compute identity hashes.');
        }

        return Identity::hash((string) $externalId, $secret);
    }

    /**
     * The webhook signing secrets of a project; several when it has several endpoints or during a rotation.
     *
     * @return list<string>
     */
    public function webhookSecrets(?string $project = null): array
    {
        $secrets = $this->projectConfig($project ?? $this->defaultProject())['webhook_secret'] ?? [];
        $secrets = is_string($secrets) ? explode(',', $secrets) : (array) $secrets;

        return array_values(array_filter(array_map(static fn ($secret): string => trim((string) $secret), $secrets), static fn (string $secret): bool => $secret !== ''));
    }

    public function defaultProject(): string
    {
        return (string) $this->config('default', 'default');
    }

    /**
     * Forgets the clients, e.g. after the config changed in a test.
     */
    public function forgetClients(): void
    {
        $this->clients = [];
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        $client = $this->client();

        if ($arguments === [] && property_exists($client, $method)) {
            return $client->{$method};
        }

        return $client->{$method}(...$arguments);
    }

    private function make(string $project): Pushee
    {
        $config = $this->projectConfig($project);
        $apiKey = $config['api_key'] ?? null;

        if (! is_string($apiKey) || $apiKey === '') {
            throw new \RuntimeException("Set the REST key of the Pushee project [{$project}] (PUSHEE_API_KEY).");
        }

        $timeout = (float) $this->config('timeout', 30);
        $factory = new HttpFactory;

        return new Pushee(
            apiKey: $apiKey,
            timeout: $timeout,
            maxRetries: (int) $this->config('max_retries', 2),
            maxRetryDelay: (float) $this->config('max_retry_delay', 60),
            httpClient: new LaravelHttpClient(fn (): Factory => $this->app->make(Factory::class), $timeout),
            requestFactory: $factory,
            streamFactory: $factory,
            // Sleep::fake() in your tests skips the waits between retries.
            sleep: static function (float $seconds): void {
                Sleep::usleep((int) round($seconds * 1_000_000));
            },
            userAgent: 'pushee-laravel/'.Pushee::VERSION,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function projectConfig(string $project): array
    {
        $config = $this->config('projects.'.$project);

        if (! is_array($config)) {
            throw new \InvalidArgumentException("The Pushee project [{$project}] is not configured in config/pushee.php.");
        }

        return $config;
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return $this->app->make('config')->get('pushee.'.$key, $default);
    }
}

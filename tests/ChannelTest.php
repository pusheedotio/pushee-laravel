<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Pushee\Exceptions\ConnectionException;
use Pushee\Exceptions\MissingScopeException;
use Pushee\Exceptions\ServerException;
use Pushee\Exceptions\ValidationException;
use Pushee\Laravel\Events\PusheeNotificationFailed;
use Pushee\Laravel\Events\PusheeNotificationSent;
use Pushee\Laravel\PusheeChannel;
use Pushee\Laravel\PusheeMessage;
use Pushee\Laravel\PusheeRoute;
use Pushee\Laravel\Tests\Fixtures\OrderShipped;
use Pushee\Laravel\Tests\Fixtures\QueuedOrderShipped;
use Pushee\Laravel\Tests\Fixtures\RoutedUser;
use Pushee\Laravel\Tests\Fixtures\User;

final class ChannelTest extends TestCase
{
    private const URL = 'https://pushee.io/api/v1/notifications';

    /** @var callable(Request): mixed What POST /notifications answers; tests replace it. */
    private $answer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->answer = fn () => Http::response(['id' => '01NOTIFICATION', 'status' => 'queued'], 202);

        Http::preventStrayRequests();
        Http::fake([
            self::URL => fn (Request $request) => ($this->answer)($request),
        ]);
    }

    public function test_it_sends_the_message_to_the_model_key_by_default(): void
    {
        Event::fake([PusheeNotificationSent::class, NotificationSent::class]);

        (new User(['id' => 7]))->notify(new OrderShipped);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->url() === self::URL
                && $request->header('Authorization') === ['Bearer sk_test_default']
                && $request->header('Accept') === ['application/json']
                && str_starts_with($request->header('User-Agent')[0], 'pushee-laravel/')
                && $request->data() === [
                    'title' => 'Order shipped',
                    'body' => 'Order #1042 is on its way.',
                    'data' => ['order_id' => 1042],
                    'external_ids' => ['7'],
                ];
        });

        Event::assertDispatched(PusheeNotificationSent::class, fn (PusheeNotificationSent $e): bool => $e->response['id'] === '01NOTIFICATION' && $e->notifiable->getKey() === 7);
        Event::assertDispatched(NotificationSent::class, fn (NotificationSent $e): bool => $e->channel === 'pushee' && $e->response['id'] === '01NOTIFICATION');
    }

    public function test_the_channel_class_works_in_via_too(): void
    {
        (new User(['id' => 7]))->notify(new OrderShipped(channel: PusheeChannel::class));

        Http::assertSentCount(1);
    }

    /**
     * @return iterable<string, array{mixed, array<string, mixed>}>
     */
    public static function routes(): iterable
    {
        yield 'external id' => ['user-42', ['external_ids' => ['user-42']]];
        yield 'int external id' => [42, ['external_ids' => ['42']]];
        yield 'list of external ids' => [['user-1', 'user-2', 'user-1'], ['external_ids' => ['user-1', 'user-2']]];
        yield 'subscribers' => [PusheeRoute::subscribers('01DEVICEA', '01DEVICEB'), ['subscriber_ids' => ['01DEVICEA', '01DEVICEB']]];
        yield 'segment' => [PusheeRoute::segment('01SEGMENT'), ['segment_id' => '01SEGMENT']];
        yield 'filters' => [PusheeRoute::filters(['match' => 'all', 'rules' => [['field' => 'tag:plan', 'op' => 'eq', 'value' => 'pro']]]), ['filters' => ['match' => 'all', 'rules' => [['field' => 'tag:plan', 'op' => 'eq', 'value' => 'pro']]]]];
        yield 'targeting array' => [['subscriber_ids' => ['01DEVICEA']], ['subscriber_ids' => ['01DEVICEA']]];
    }

    /**
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('routes')]
    public function test_route_notification_for_pushee_decides_the_audience(mixed $route, array $expected): void
    {
        RoutedUser::$route = fn () => $route;

        (new RoutedUser(['id' => 7]))->notify(new OrderShipped);

        Http::assertSent(fn (Request $request): bool => array_diff_key($request->data(), array_flip(['title', 'body', 'data'])) === $expected);
    }

    public function test_an_empty_route_sends_nothing(): void
    {
        RoutedUser::$route = fn () => null;
        (new RoutedUser(['id' => 7]))->notify(new OrderShipped);

        RoutedUser::$route = fn () => [];
        (new RoutedUser(['id' => 7]))->notify(new OrderShipped);

        Http::assertNothingSent();
    }

    public function test_an_invalid_route_is_a_clear_error(): void
    {
        RoutedUser::$route = fn () => ['foo' => 'bar'];

        $this->expectException(\InvalidArgumentException::class);
        (new RoutedUser(['id' => 7]))->notify(new OrderShipped);
    }

    public function test_on_demand_notifications_use_the_given_route(): void
    {
        Notification::route('pushee', ['user-1', 'user-2'])->notify(new OrderShipped);

        Http::assertSent(fn (Request $request): bool => $request['external_ids'] === ['user-1', 'user-2']);
    }

    public function test_the_fallback_can_read_an_attribute_or_be_turned_off(): void
    {
        config(['pushee.routing.fallback' => 'uuid']);
        (new User(['id' => 7, 'uuid' => 'a1b2']))->notify(new OrderShipped);
        Http::assertSent(fn (Request $request): bool => $request['external_ids'] === ['a1b2']);

        config(['pushee.routing.fallback' => null]);
        (new User(['id' => 8]))->notify(new OrderShipped);
        Http::assertSentCount(1);
    }

    public function test_a_message_with_its_own_audience_ignores_the_route(): void
    {
        RoutedUser::$route = fn () => 'user-42';

        (new RoutedUser(['id' => 7]))->notify(new OrderShipped(fn () => PusheeMessage::create('Sale')->toSegment('01SEGMENT')));

        Http::assertSent(fn (Request $request): bool => $request->data() === ['title' => 'Sale', 'segment_id' => '01SEGMENT']);
    }

    public function test_to_pushee_may_return_null_or_an_array(): void
    {
        (new User(['id' => 7]))->notify(new OrderShipped(fn () => null));
        Http::assertNothingSent();

        (new User(['id' => 7]))->notify(new OrderShipped(fn () => ['title' => 'Raw', 'template_id' => '01TEMPLATE']));
        Http::assertSent(fn (Request $request): bool => $request->data() === ['title' => 'Raw', 'template_id' => '01TEMPLATE', 'external_ids' => ['7']]);
    }

    public function test_a_notification_without_to_pushee_is_a_logic_error(): void
    {
        $this->expectException(\LogicException::class);

        app(PusheeChannel::class)->send(new User(['id' => 1]), new class extends \Illuminate\Notifications\Notification {});
    }

    public function test_the_message_can_pick_another_project(): void
    {
        (new User(['id' => 7]))->notify(new OrderShipped(fn () => PusheeMessage::create('Hi')->project('marketing')));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://pushee.io/api/v1/notifications'
            && $request->header('Authorization') === ['Bearer sk_test_marketing']);
    }

    public function test_the_idempotency_key_comes_from_the_notification_id_and_the_recipient(): void
    {
        $notification = new OrderShipped;
        $notification->id = '9a1c3d5e-0000-4000-8000-000000000001';

        (new User(['id' => 7]))->notify($notification);
        (new User(['id' => 7]))->notify($notification);
        (new User(['id' => 8]))->notify($notification);

        $keys = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('Idempotency-Key')[0])->all();

        $this->assertStringStartsWith('laravel:9a1c3d5e-0000-4000-8000-000000000001:', $keys[0]);
        $this->assertLessThanOrEqual(255, strlen($keys[0]));
        $this->assertSame($keys[0], $keys[1]);
        $this->assertNotSame($keys[0], $keys[2]);
    }

    public function test_each_recipient_of_one_send_gets_its_own_key(): void
    {
        Notification::send([new User(['id' => 1]), new User(['id' => 2])], new OrderShipped);

        $keys = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('Idempotency-Key')[0]);

        $this->assertCount(2, $keys->unique());
    }

    public function test_a_given_idempotency_key_wins(): void
    {
        (new User(['id' => 7]))->notify(new OrderShipped(fn () => PusheeMessage::create('Hi')->idempotencyKey('order-1042')));

        Http::assertSent(fn (Request $request): bool => $request->header('Idempotency-Key') === ['order-1042']);
    }

    public function test_a_retried_queued_notification_reuses_its_key(): void
    {
        config(['pushee.max_retries' => 0]);
        Queue::fake();
        $this->answer = Http::sequence()
            ->push(['message' => 'Server Error'], 500)
            ->push(['id' => '01NOTIFICATION'], 202);

        Notification::route('pushee', 'user-42')->notify(new QueuedOrderShipped);

        /** @var SendQueuedNotifications $job */
        $job = Queue::pushed(SendQueuedNotifications::class)->first();

        try {
            unserialize(serialize($job))->handle(app(ChannelManager::class));
            $this->fail('The first attempt should fail.');
        } catch (ServerException) {
            // The queue would retry the job.
        }

        unserialize(serialize($job))->handle(app(ChannelManager::class));

        $keys = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('Idempotency-Key')[0]);
        $this->assertCount(2, $keys);
        $this->assertSame($keys[0], $keys[1]);
        $this->assertStringStartsWith('laravel:', $keys[0]);
    }

    public function test_the_sdk_retries_a_5xx_with_the_same_key(): void
    {
        $this->answer = Http::sequence()
            ->push(['message' => 'Bad gateway'], 502)
            ->push(['id' => '01NOTIFICATION'], 202);

        (new User(['id' => 7]))->notify(new OrderShipped);

        $keys = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('Idempotency-Key')[0]);
        $this->assertCount(2, $keys);
        $this->assertSame($keys[0], $keys[1]);
    }

    public function test_failures_dispatch_both_failure_events_and_rethrow(): void
    {
        Event::fake([PusheeNotificationFailed::class, NotificationFailed::class, PusheeNotificationSent::class]);
        $this->answer = fn () => Http::response(['message' => 'The title field is required.', 'errors' => ['title' => ['The title field is required.']]], 422);

        try {
            (new User(['id' => 7]))->notify(new OrderShipped);
            $this->fail('No exception');
        } catch (ValidationException $e) {
            $this->assertSame(['title' => ['The title field is required.']], $e->errors);
        }

        Event::assertDispatched(PusheeNotificationFailed::class, fn (PusheeNotificationFailed $e): bool => $e->exception instanceof ValidationException);
        Event::assertDispatched(NotificationFailed::class, fn (NotificationFailed $e): bool => $e->channel === 'pushee' && $e->data['exception'] instanceof ValidationException);
        Event::assertNotDispatched(PusheeNotificationSent::class);
    }

    public function test_a_key_without_the_scope_fails_with_the_scope_named(): void
    {
        Event::fake([NotificationFailed::class]);
        $this->answer = fn () => Http::response(['message' => 'This API key lacks the notifications:write scope.', 'required_scope' => 'notifications:write'], 403);

        try {
            (new User(['id' => 7]))->notify(new OrderShipped);
            $this->fail('No exception');
        } catch (MissingScopeException $e) {
            $this->assertSame('notifications:write', $e->requiredScope);
        }

        Event::assertDispatched(NotificationFailed::class, fn (NotificationFailed $e): bool => $e->data['exception'] instanceof MissingScopeException);
        Http::assertSentCount(1);
    }

    public function test_failures_can_be_reported_without_throwing(): void
    {
        config(['pushee.throw_on_failure' => false]);
        Event::fake([NotificationFailed::class]);
        $this->answer = fn () => Http::response(['message' => 'Quota used up.', 'code' => 'push_limit_reached'], 402);

        (new User(['id' => 7]))->notify(new OrderShipped);

        Event::assertDispatched(NotificationFailed::class);
    }

    public function test_connection_errors_are_reported_as_failures(): void
    {
        config(['pushee.max_retries' => 0]);
        Event::fake([NotificationFailed::class]);
        $this->answer = fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 7');

        try {
            (new User(['id' => 7]))->notify(new OrderShipped);
            $this->fail('No exception');
        } catch (ConnectionException $e) {
            $this->assertStringContainsString('cURL error 7', $e->getMessage());
        }

        Event::assertDispatched(NotificationFailed::class);
    }
}

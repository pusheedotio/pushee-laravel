<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Pushee\Laravel\Events\PusheeWebhookReceived;
use Pushee\Webhook;

final class WebhookRouteTest extends TestCase
{
    private const TEST_VECTOR_SECRET = 'whsec_KEEP_THIS_ON_YOUR_SERVER_0123456789abcdef';

    private const BODY = '{"id":"01jg0000000000000000000000","type":"webhook.test","created_at":"2026-01-01T00:00:00.000Z","project_id":"01jf0000000000000000000000","data":{"webhook_id":"01jh0000000000000000000000","message":"This is a test event from Pushee."}}';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('pushee.webhooks.path', '/pushee/webhook');
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function deliver(string $body, array $headers): TestResponse
    {
        $server = [];

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $this->call('POST', '/pushee/webhook', [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], $body);
    }

    public function test_a_signed_event_is_dispatched(): void
    {
        Event::fake([PusheeWebhookReceived::class, 'pushee.webhook.test']);

        $this->deliver(self::BODY, ['Pushee-Signature' => Webhook::sign(self::BODY, self::TEST_VECTOR_SECRET)])->assertNoContent();

        Event::assertDispatched(PusheeWebhookReceived::class, fn (PusheeWebhookReceived $e): bool => $e->type === 'webhook.test'
            && $e->id === '01jg0000000000000000000000'
            && $e->data['webhook_id'] === '01jh0000000000000000000000');
        Event::assertDispatched('pushee.webhook.test');
    }

    public function test_the_documented_test_vector_is_accepted_at_its_time(): void
    {
        Event::fake([PusheeWebhookReceived::class]);
        $this->travelTo(Carbon::createFromTimestamp(1767225600));

        $this->deliver(self::BODY, ['Pushee-Signature' => 't=1767225600,v1=d00ff153b34e21cbbf326fbeeced36a0c80ef97403314a7c3294daef5eebf7e1'])->assertNoContent();
    }

    public function test_bad_signatures_are_refused(): void
    {
        Event::fake([PusheeWebhookReceived::class]);

        $this->deliver(self::BODY, [])->assertStatus(400);
        $this->deliver(self::BODY, ['Pushee-Signature' => Webhook::sign(self::BODY, 'whsec_wrong')])->assertStatus(400);
        $this->deliver(self::BODY.' ', ['Pushee-Signature' => Webhook::sign(self::BODY, self::TEST_VECTOR_SECRET)])->assertStatus(400);
        $this->deliver(self::BODY, ['Pushee-Signature' => Webhook::sign(self::BODY, self::TEST_VECTOR_SECRET, time() - 3600)])->assertStatus(400);
        $this->deliver('[]', ['Pushee-Signature' => Webhook::sign('[]', self::TEST_VECTOR_SECRET)])->assertStatus(400);

        Event::assertNotDispatched(PusheeWebhookReceived::class);
    }

    public function test_any_configured_secret_is_accepted(): void
    {
        Event::fake([PusheeWebhookReceived::class]);
        config(['pushee.projects.default.webhook_secret' => 'whsec_new,'.self::TEST_VECTOR_SECRET]);

        $this->deliver(self::BODY, ['Pushee-Signature' => Webhook::sign(self::BODY, self::TEST_VECTOR_SECRET)])->assertNoContent();
    }

    public function test_a_repeated_event_is_handled_once(): void
    {
        Event::fake([PusheeWebhookReceived::class]);
        $headers = ['Pushee-Signature' => Webhook::sign(self::BODY, self::TEST_VECTOR_SECRET)];

        $this->deliver(self::BODY, $headers)->assertNoContent();
        $this->deliver(self::BODY, $headers)->assertNoContent();

        Event::assertDispatchedTimes(PusheeWebhookReceived::class, 1);
    }

    public function test_a_failing_listener_lets_the_retry_through(): void
    {
        $calls = 0;
        Event::listen(PusheeWebhookReceived::class, function () use (&$calls): void {
            if (++$calls === 1) {
                throw new \RuntimeException('Listener failed');
            }
        });
        $headers = ['Pushee-Signature' => Webhook::sign(self::BODY, self::TEST_VECTOR_SECRET)];

        $this->deliver(self::BODY, $headers)->assertStatus(500);
        $this->deliver(self::BODY, $headers)->assertNoContent();

        $this->assertSame(2, $calls);
    }

    public function test_a_missing_secret_is_a_server_error(): void
    {
        config(['pushee.projects.default.webhook_secret' => null]);

        $this->deliver(self::BODY, ['Pushee-Signature' => Webhook::sign(self::BODY, self::TEST_VECTOR_SECRET)])->assertStatus(500);
    }

    public function test_the_middleware_can_guard_your_own_route_for_another_project(): void
    {
        config(['pushee.projects.marketing.webhook_secret' => 'whsec_marketing']);
        Route::post('/hooks/marketing', fn () => response('ok'))->middleware('pushee.signature:marketing');

        $this->call('POST', '/hooks/marketing', [], [], [], ['HTTP_PUSHEE_SIGNATURE' => Webhook::sign(self::BODY, 'whsec_marketing')], self::BODY)->assertOk();
        $this->call('POST', '/hooks/marketing', [], [], [], ['HTTP_PUSHEE_SIGNATURE' => Webhook::sign(self::BODY, self::TEST_VECTOR_SECRET)], self::BODY)->assertStatus(400);
    }
}

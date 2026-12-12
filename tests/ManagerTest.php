<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Pushee\Exceptions\RateLimitException;
use Pushee\Laravel\Facades\Pushee;
use Pushee\Laravel\PusheeManager;
use Pushee\Laravel\PusheeMessage;
use Pushee\Laravel\PusheeRoute;

final class ManagerTest extends TestCase
{
    public function test_the_facade_sends_directly(): void
    {
        Http::fake(['pushee.io/api/v1/notifications' => Http::response(['id' => '01N'], 202)]);

        $result = Pushee::send(PusheeMessage::create('Hi'), 'user-42', 'welcome-user-42');

        $this->assertSame(['id' => '01N'], $result);
        Http::assertSent(fn (Request $request): bool => $request->data() === ['title' => 'Hi', 'external_ids' => ['user-42']]
            && $request->header('Idempotency-Key') === ['welcome-user-42']);
    }

    public function test_send_accepts_arrays_routes_and_audiences_on_the_message(): void
    {
        Http::fake(['pushee.io/api/v1/notifications' => Http::response(['id' => '01N'], 202)]);

        Pushee::send(['title' => 'Raw', 'all' => true]);
        Pushee::send(PusheeMessage::create('Seg'), PusheeRoute::segment('01S'));

        Http::assertSent(fn (Request $request): bool => $request->data() === ['title' => 'Raw', 'all' => true]);
        Http::assertSent(fn (Request $request): bool => $request->data() === ['title' => 'Seg', 'segment_id' => '01S'] && $request->hasHeader('Idempotency-Key'));
    }

    public function test_send_without_audience_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Pushee::send(PusheeMessage::create('Hi'));
    }

    public function test_the_facade_exposes_every_resource_of_the_default_project(): void
    {
        Http::fake([
            'pushee.io/api/v1/subscribers*' => Http::response(['data' => [['id' => '01D']], 'next_cursor' => null]),
            'pushee.io/api/v1/ping' => Http::response(['project' => '01P']),
        ]);

        $this->assertSame(['project' => '01P'], Pushee::ping());
        $this->assertSame('01D', Pushee::subscribers()->list(['external_id' => 'user-42'])->data[0]['id']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://pushee.io/api/v1/subscribers?external_id=user-42');
    }

    public function test_the_facade_uploads_media(): void
    {
        Http::fake(['pushee.io/api/v1/media' => Http::response(['url' => 'https://pushee.io/media/01P/01F.png'], 201)]);

        $this->assertSame('https://pushee.io/media/01P/01F.png', Pushee::media()->upload('iVBORw0KGgo='));
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['data'] === 'iVBORw0KGgo=');
    }

    public function test_projects_have_their_own_client(): void
    {
        $manager = app(PusheeManager::class);

        $this->assertNotSame($manager->client(), Pushee::project('marketing'));
        $this->assertSame($manager->client('marketing'), $manager->project('marketing'));

        $this->expectException(\InvalidArgumentException::class);
        $manager->client('missing');
    }

    public function test_a_missing_key_is_a_clear_error(): void
    {
        config(['pushee.projects.default.api_key' => null]);

        $this->expectExceptionMessage('PUSHEE_API_KEY');
        Pushee::client();
    }

    public function test_the_identity_hash_uses_the_project_secret(): void
    {
        $this->assertSame(hash_hmac('sha256', 'user-42', 'identity-secret'), Pushee::identityHash('user-42'));
        $this->assertSame(hash_hmac('sha256', '42', 'identity-secret'), Pushee::identityHash(42));

        $this->expectException(\RuntimeException::class);
        Pushee::identityHash('user-42', 'marketing');
    }

    public function test_webhook_secrets_may_be_a_list(): void
    {
        config(['pushee.projects.default.webhook_secret' => 'whsec_a, whsec_b,']);
        $this->assertSame(['whsec_a', 'whsec_b'], Pushee::webhookSecrets());

        config(['pushee.projects.default.webhook_secret' => ['whsec_c']]);
        $this->assertSame(['whsec_c'], Pushee::webhookSecrets());
    }

    public function test_rate_limits_wait_with_laravels_sleep(): void
    {
        Sleep::fake();
        Http::fake(['pushee.io/api/v1/ping' => Http::sequence()
            ->push(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '2'])
            ->push(['project' => '01P'])]);

        $this->assertSame(['project' => '01P'], Pushee::ping());
        Sleep::assertSleptTimes(1);
        Sleep::assertSequence([Sleep::usleep(2_000_000)]);
    }

    public function test_a_long_retry_after_is_not_waited_for(): void
    {
        Http::fake(['pushee.io/api/v1/imports' => Http::response(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '1800'])]);

        try {
            Pushee::imports()->create(['platform' => 'ios', 'app_identifier' => 'com.acme', 'csv' => 'id']);
            $this->fail('No exception');
        } catch (RateLimitException $e) {
            $this->assertSame(1800, $e->retryAfter);
        }

        Http::assertSentCount(1);
    }
}

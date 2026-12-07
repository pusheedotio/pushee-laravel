<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests;

use PHPUnit\Framework\TestCase as BaseTestCase;
use Pushee\Laravel\PusheeMessage;
use Pushee\Laravel\PusheeRoute;

final class MessageTest extends BaseTestCase
{
    public function test_every_field_maps_to_the_api(): void
    {
        $message = PusheeMessage::create('Order shipped', 'On its way.')
            ->localized('de', 'Bestellung verschickt', 'Unterwegs.')
            ->localized(['fr' => ['title' => 'Commande expédiée'], 'es' => ['body' => 'En camino.']])
            ->template('01TEMPLATE')
            ->image('https://cdn.example.com/1042.jpg')
            ->data(['order_id' => 1042])
            ->with('beta', true)
            ->url('acme://orders/1042')
            ->action('track', 'Track')
            ->action('help', 'Help')
            ->collapseId('order-1042')
            ->threadId('orders')
            ->timeSensitive()
            ->androidChannel('orders')
            ->toSegment('01SEGMENT')
            ->sendAtLocalTime('09:30', new \DateTimeImmutable('2026-12-24'))
            ->throttle(500)
            ->ignoreFrequencyCap()
            ->extra(['future_field' => 'x']);

        $this->assertSame([
            'title' => 'Order shipped',
            'body' => 'On its way.',
            'localized' => [
                'de' => ['title' => 'Bestellung verschickt', 'body' => 'Unterwegs.'],
                'fr' => ['title' => 'Commande expédiée'],
                'es' => ['body' => 'En camino.'],
            ],
            'template_id' => '01TEMPLATE',
            'image_url' => 'https://cdn.example.com/1042.jpg',
            'data' => ['order_id' => 1042, 'beta' => true],
            'launch_url' => 'acme://orders/1042',
            'actions' => [['id' => 'track', 'title' => 'Track'], ['id' => 'help', 'title' => 'Help']],
            'collapse_id' => 'order-1042',
            'thread_id' => 'orders',
            'ios_interruption_level' => 'time-sensitive',
            'android_channel_id' => 'orders',
            'segment_id' => '01SEGMENT',
            'schedule' => ['mode' => 'local', 'time' => '09:30', 'date' => '2026-12-24'],
            'throttle_per_minute' => 500,
            'ignore_frequency_cap' => true,
            'future_field' => 'x',
        ], $message->toArray());
        $this->assertTrue($message->hasAudience());
    }

    public function test_url_sets_the_launch_url_or_a_data_key_when_one_is_named(): void
    {
        $this->assertSame(
            ['title' => 'Hi', 'launch_url' => 'https://acme.test/orders/1'],
            PusheeMessage::create('Hi')->url('https://acme.test/orders/1')->toArray(),
        );
        $this->assertSame(
            ['title' => 'Hi', 'data' => ['deep_link' => 'acme://orders/1']],
            PusheeMessage::create('Hi')->url('acme://orders/1', 'deep_link')->toArray(),
        );
    }

    public function test_a_new_audience_replaces_the_previous_one(): void
    {
        $message = PusheeMessage::create('Hi')->toSegment('01SEGMENT')->toExternalIds(['a', 'b'])->toSubscribers('01D')->toAll();

        $this->assertSame(['title' => 'Hi', 'all' => true], $message->toArray());

        $message->toFilters(['match' => 'any', 'rules' => []]);
        $this->assertSame(['title' => 'Hi', 'filters' => ['match' => 'any', 'rules' => []]], $message->toArray());

        $message->to(PusheeRoute::externalIds(7));
        $this->assertSame(['title' => 'Hi', 'external_ids' => ['7']], $message->toArray());
    }

    public function test_a_message_without_audience_has_none(): void
    {
        $this->assertFalse(PusheeMessage::create('Hi')->hasAudience());
        $this->assertFalse(PusheeMessage::fromArray(['title' => 'Hi', 'all' => false])->hasAudience());
        $this->assertTrue(PusheeMessage::fromArray(['title' => 'Hi', 'all' => true])->hasAudience());
    }

    public function test_schedules(): void
    {
        $at = new \DateTimeImmutable('2026-12-24T09:00:00+01:00');

        $this->assertSame(['mode' => 'at', 'at' => '2026-12-24T09:00:00+01:00'], PusheeMessage::create('x')->sendAt($at)->toArray()['schedule']);
        $this->assertSame(['mode' => 'at', 'at' => '2026-12-24T08:00:00Z'], PusheeMessage::create('x')->sendAt('2026-12-24T08:00:00Z')->toArray()['schedule']);
        $this->assertSame(['mode' => 'local', 'time' => '08:00'], PusheeMessage::create('x')->sendAtLocalTime('08:00')->toArray()['schedule']);
        $this->assertArrayNotHasKey('schedule', PusheeMessage::create('x')->sendAt($at)->sendNow()->toArray());
    }

    public function test_ab_tests(): void
    {
        $message = PusheeMessage::create('Base')->toAll()->abTest(
            [[], ['title' => 'Shorter', 'weight' => 50]],
            ['mode' => 'winner', 'metric' => 'clicked', 'test_percent' => 20, 'wait_minutes' => 60],
        );

        $this->assertSame(
            '{"title":"Base","all":true,"variants":[{},{"title":"Shorter","weight":50}],"ab_test":{"mode":"winner","metric":"clicked","test_percent":20,"wait_minutes":60}}',
            json_encode($message->toArray()),
        );
    }

    public function test_channel_options_are_not_part_of_the_body(): void
    {
        $message = PusheeMessage::create('Hi')->idempotencyKey('order-1042')->project('marketing');

        $this->assertSame(['title' => 'Hi'], $message->toArray());
        $this->assertSame('order-1042', $message->getIdempotencyKey());
        $this->assertSame('marketing', $message->getProject());
    }

    public function test_a_localized_variant_needs_content(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PusheeMessage::create('Hi')->localized('de');
    }

    public function test_routes(): void
    {
        $this->assertNull(PusheeRoute::from(null));
        $this->assertNull(PusheeRoute::from(''));
        $this->assertSame(['external_ids' => ['a']], PusheeRoute::from('a')?->toArray());
        $this->assertSame(['all' => true], PusheeRoute::all()->toArray());
        $this->assertSame(['segment_id' => 'S'], PusheeRoute::from(['segment_id' => 'S'])?->toArray());

        $this->expectException(\InvalidArgumentException::class);
        PusheeRoute::subscribers();
    }
}

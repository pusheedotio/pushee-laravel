<?php

declare(strict_types=1);

namespace Pushee\Laravel;

/**
 * Who a notification goes to: the targeting fields of POST /api/v1/notifications.
 *
 * Return one from `routeNotificationForPushee()`, or a string / list of strings (external ids).
 */
final class PusheeRoute
{
    /**
     * @param  array<string, mixed>  $targeting  exactly one targeting field
     */
    private function __construct(private readonly array $targeting) {}

    public static function externalIds(string|int|\Stringable ...$ids): self
    {
        return new self(['external_ids' => self::strings($ids)]);
    }

    public static function subscribers(string ...$ids): self
    {
        return new self(['subscriber_ids' => self::strings($ids)]);
    }

    public static function segment(string $segmentId): self
    {
        return new self(['segment_id' => $segmentId]);
    }

    /**
     * An ad-hoc audience: `['match' => 'all', 'rules' => [...]]`.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function filters(array $definition): self
    {
        return new self(['filters' => $definition]);
    }

    public static function all(): self
    {
        return new self(['all' => true]);
    }

    /**
     * Normalises what `routeNotificationFor('pushee')` returned: a route, an external id, a list of
     * external ids, or an array with a targeting key (`['subscriber_ids' => [...]]`). Null and empty
     * lists are null (nobody to send to).
     */
    public static function from(mixed $value): ?self
    {
        return match (true) {
            $value instanceof self => $value,
            $value === null, $value === '', $value === [] => null,
            is_string($value), is_int($value), $value instanceof \Stringable => self::externalIds($value),
            is_array($value) && array_is_list($value) => self::externalIds(...array_values(array_filter($value, static fn ($id): bool => $id !== null && $id !== ''))),
            is_array($value) && self::isTargeting($value) => new self($value),
            default => throw new \InvalidArgumentException('routeNotificationForPushee() must return a PusheeRoute, an external id, a list of external ids or null.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->targeting;
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private static function isTargeting(array $value): bool
    {
        return count($value) === 1 && in_array(array_key_first($value), PusheeMessage::TARGETING, true);
    }

    /**
     * @param  array<array-key, string|int|\Stringable>  $ids
     * @return list<string>
     */
    private static function strings(array $ids): array
    {
        if ($ids === []) {
            throw new \InvalidArgumentException('A Pushee route needs at least one id.');
        }

        return array_values(array_unique(array_map('strval', $ids)));
    }
}

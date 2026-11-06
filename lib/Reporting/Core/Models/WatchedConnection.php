<?php

namespace Siren\Reporting\Core\Models;

use DateTimeImmutable;

/**
 * One connection the health scan watches, and when it last had activity.
 *
 * Activity is anything that shows the connection works: an accepted
 * delivery, a sale or visit recorded on its store, or a connector's report.
 * Each source reads it from what is already recorded.
 */
final class WatchedConnection
{
    /** A store platform's connection, such as Shopify or Stripe, on one Property. */
    public const KIND_INBOUND = 'inbound';

    /** A WordPress site connected through the Siren connector. */
    public const KIND_SITE = 'site';

    /**
     * @param string $kind One of the KIND_ constants.
     * @param string $key The connection within its kind, unique in the org.
     * @param string $source The platform, such as `shopify`, or `wordpress`.
     * @param string $name The platform's name, such as Shopify.
     * @param DateTimeImmutable|null $lastActivityAt Null when nothing has happened on it yet.
     * @param DateTimeImmutable|null $since When it was set up, when known. Before any activity it is idle from then.
     * @param array<string, mixed> $context What its probes need, such as the connection itself.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $key,
        public readonly ?int $propertyId,
        public readonly string $propertyName,
        public readonly string $source,
        public readonly string $name,
        public readonly ?DateTimeImmutable $lastActivityAt,
        public readonly ?DateTimeImmutable $since = null,
        public readonly array $context = []
    ) {
    }

    public static function inboundKey(int $propertyId, string $sourceSlug): string
    {
        return $propertyId . ':' . $sourceSlug;
    }

    public function identity(): string
    {
        return $this->kind . '|' . $this->key;
    }

    /** The same connection, with a later activity time when the given one is newer. */
    public function withActivity(?DateTimeImmutable $at): self
    {
        if ($at === null || ($this->lastActivityAt !== null && $this->lastActivityAt >= $at)) {
            return $this;
        }

        return new self($this->kind, $this->key, $this->propertyId, $this->propertyName, $this->source, $this->name, $at, $this->since, $this->context);
    }

    /** Whether nothing has happened on it for longer than the given seconds. */
    public function isIdle(DateTimeImmutable $now, int $seconds): bool
    {
        $last = $this->lastActivityAt ?? $this->since;

        return $last === null || $now->getTimestamp() - $last->getTimestamp() > $seconds;
    }
}

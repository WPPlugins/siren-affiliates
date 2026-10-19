<?php

namespace Siren\Inbound\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * The sweep that settles held storefront orders whose hold ended unclaimed, in every org.
 *
 * A durable schedule on the SaaS dispatches it, and
 * {@see \Siren\Inbound\Service\Handlers\HandleSettleExpiredHeldOrders} walks
 * each org. Idempotent within a short window, so two overlapping ticks
 * collapse to one sweep. Settling is safe to repeat in any case, since an
 * order is recorded at most once.
 */
final class SettleExpiredHeldOrders implements Task, IsIdempotent
{
    public function idempotencyKey(): string
    {
        return 'siren_settle_expired_held_orders';
    }

    public function idempotencyTtlSeconds(): int
    {
        return 300;
    }

    public static function getId(): string
    {
        return 'siren_settle_expired_held_orders';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        return new static();
    }
}

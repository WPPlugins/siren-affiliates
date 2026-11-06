<?php

namespace Siren\Coupons\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Records the coupon uses of sales Siren recorded before it kept coupon
 * uses, a bounded batch at a time, once the store can be asked about its
 * orders.
 *
 * The update runs while plugins load, before WooCommerce can read an order,
 * so it dispatches this to run later. Each run picks up where the last one
 * stopped and queues the next run until every sale was read. See
 * {@see \Siren\Coupons\Service\Handlers\HandleImportEarlierSaleCouponUses}
 * and {@see \Siren\Coupons\Service\Services\EarlierCouponUseQueue}.
 *
 * The round sets the idempotency key apart, so a repeated dispatch of one
 * run is dropped while the next run is not.
 */
final class ImportEarlierSaleCouponUses implements Task, IsIdempotent
{
    public function __construct(private readonly int $round = 0)
    {
    }

    public function getRound(): int
    {
        return $this->round;
    }

    public function idempotencyKey(): string
    {
        return self::getId() . ':' . $this->round;
    }

    public function idempotencyTtlSeconds(): int
    {
        return 300;
    }

    public static function getId(): string
    {
        return 'siren_import_earlier_sale_coupon_uses';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return ['round' => $this->round];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        $round = $payload['round'] ?? 0;

        return new static(is_int($round) && $round >= 0 ? $round : 0);
    }
}

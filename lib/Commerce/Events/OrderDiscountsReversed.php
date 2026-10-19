<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired by integration event bindings when an order with discounts is
 * refunded or cancelled.
 *
 * Mirror of {@see OrderDiscountsDetected} for the reversal direction: domain
 * listeners restore whatever the original discount consumed (e.g. re-credit a
 * redeemed internal-currency balance).
 *
 * Idempotency is owned by the core ledger: the reversal is keyed on the
 * platform reference, so reprocessing the same refund does not double-credit.
 */
final class OrderDiscountsReversed implements Event
{
    /**
     * @param array<array{currency: string, dollarAmount: float}> $discounts
     * @param string $userType The mapping type the user id is linked under:
     *        `user` for the platform's own user, or
     *        `wordpress_user@property:<id>` on Siren Cloud for a connected
     *        site's WordPress user. See
     *        {@see \Siren\EventForwarding\Core\Services\ForwardedBinding::userType()}.
     */
    public function __construct(
        protected readonly int $userId,
        protected readonly string $platformReference,
        protected readonly array $discounts,
        protected readonly string $userType = 'user'
    ) {
    }

    /**
     * @return array<array{currency: string, dollarAmount: float}>
     */
    public function getDiscounts(): array
    {
        return $this->discounts;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    /**
     * The mapping type {@see getUserId()} is linked under.
     */
    public function getUserType(): string
    {
        return $this->userType;
    }

    public function getPlatformReference(): string
    {
        return $this->platformReference;
    }

    public static function getId(): string
    {
        return 'order_discounts_reversed';
    }
}

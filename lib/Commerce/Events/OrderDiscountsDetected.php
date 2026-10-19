<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired by integration event bindings when an order completes with discounts.
 *
 * Carries raw platform data: the customer's user ID, per-currency discount
 * amounts, and a platform reference string. Domain listeners (Credits, etc.)
 * filter for relevant discounts and process accordingly.
 *
 * Idempotency is owned by the core ledger: redemption is keyed on the platform
 * reference, so reprocessing the same order does not double-debit.
 */
final class OrderDiscountsDetected implements Event
{
    /**
     * @param array<array{currency: string, dollarAmount: float}> $discounts
     * @param string|null $holdToken Checkout-session hold token, when the order
     *        was placed against a credit hold. NULL for fallback / pre-feature
     *        orders. Integration transformers fill this in (Phase 2).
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
        protected readonly ?string $holdToken = null,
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

    /**
     * Checkout-session hold token, or NULL when the order carries no hold.
     */
    public function getHoldToken(): ?string
    {
        return $this->holdToken;
    }

    public static function getId(): string
    {
        return 'order_discounts_detected';
    }
}

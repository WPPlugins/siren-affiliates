<?php

namespace Siren\Coupons\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Coupons\Database\Service\Datastores\Coupon\CouponsTable;
use Siren\Coupons\Database\Service\Datastores\CouponIdentity\CouponIdentitiesTable;
use Siren\Coupons\Database\Service\Datastores\CouponMergeSuggestion\CouponMergeSuggestionsTable;
use Siren\Coupons\Database\Service\Datastores\CouponUse\CouponUsesTable;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Contributes the coupon tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterCouponsExpectedTables implements CanHandle
{
    /**
     * The status report checks tables themselves, so it takes the tables.
     */
    public function __construct(
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CouponsTable $coupons,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CouponIdentitiesTable $identities,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CouponUsesTable $uses,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CouponMergeSuggestionsTable $suggestions,
    ) {
    }

    /**
     * @param ExpectedTablesRequested $event
     */
    public function handle(Event $event): void
    {
        $event->addTable($this->coupons);
        $event->addTable($this->identities);
        $event->addTable($this->uses);
        $event->addTable($this->suggestions);
    }
}

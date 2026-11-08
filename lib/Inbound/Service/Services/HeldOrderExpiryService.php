<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Models\InboundHeldOrder;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Validations\Core\SaleLineLimits;
use Throwable;

/**
 * Settles held orders whose hold ended with no checkout claim.
 *
 * A storefront source such as Shopify holds an order that arrived with no
 * carrier for {@see StorefrontAttributionService::HOLD_HOURS} hours, so a
 * claim from the Thank you page can still credit the referring collaborator.
 * When the hold ends unclaimed, the order is settled here, for the current
 * org:
 *
 * - When it sells a product whose active owner is in an active program that
 *   rewards product sales, it is recorded on a fresh opportunity, exactly as
 *   an unreferred Stripe order is recorded straight away
 *   ({@see \Siren\Inbound\Service\Sources\GenericCommerceSource::ownedProductSale()}).
 *   It is recorded with the lines the webhook stored when it held the order,
 *   stamped with the owners as they stand now. Only the owners are engaged
 *   on that opportunity, so no referral program pays.
 * - When a claim for it already stands, because the claim and the webhook ran
 *   at the same moment and missed each other, it is credited to the claimed
 *   opportunity, as the claim itself would have done.
 * - When the customer who placed it already bought through Siren, it is
 *   credited to the opportunity that customer is mapped to, the way WordPress
 *   finds a returning buyer from their account when no cookie names a newer
 *   referral. The engine decides what the repeat sale earns.
 * - When one of its coupon codes is an active collaborator's coupon, it is
 *   recorded on a fresh opportunity with those codes raised on it, exactly
 *   as an unreferred order that used one is recorded straight away
 *   ({@see \Siren\Inbound\Service\Sources\GenericCommerceSource::couponSale()}).
 *   Its product owners are engaged on it too.
 * - Otherwise it is recorded with no opportunity. It earns nothing and opens
 *   nothing, exactly as an unreferred order that arrives with no hold is
 *   recorded straight away
 *   ({@see \Siren\Inbound\Service\Sources\GenericCommerceSource::unreferredSale()}),
 *   because a store's sales are Siren data. An order held before held orders
 *   kept their lines is recorded with one line for its total. Lines that could
 *   not be recorded leave it dropped.
 *
 * Each order is recorded at most once. Every order is settled in its own
 * unit of work, which takes the held row before anything is recorded. A
 * claim releasing the same row at the same moment makes that wait, and once
 * it commits the order's transaction is there to see, so the sweep records
 * nothing. Whatever slips past that, such as two sweeps at once, meets the
 * order's unique sale claim in {@see SaleIngestion}, which lets one
 * sale through. The side that loses undoes its writes, so it leaves no empty
 * opportunity behind.
 *
 * While the org's engine is paused nothing is settled and its orders stay
 * held. A claim that arrives while the engine is paused is queued and
 * replayed once the engine reopens ({@see PausedIngestQueue}). So nothing is
 * settled either while the org still has paused events waiting, or when the
 * queue cannot be read: one of them may be the claim for an expired order,
 * and settling the order first would pay its owners and leave the referring
 * collaborator unpaid. The orders are settled on the first sweep after the
 * queue has drained.
 *
 * @see \Siren\Inbound\Service\Rest\RecordStorefrontOrderClaim
 * @see \Siren\Inbound\Service\Handlers\HandleSettleExpiredHeldOrders
 */
class HeldOrderExpiryService
{
    /** Recorded for its product owners on a fresh opportunity. */
    public const OUTCOME_OWNERS = 'owners';

    /** Credited to the opportunity a claim that already stood names. */
    public const OUTCOME_CLAIM = 'claim';

    /** Recorded on a fresh opportunity for a collaborator's coupon it used. */
    public const OUTCOME_COUPON = 'coupon';

    /** Credited to the opportunity the returning customer is mapped to. */
    public const OUTCOME_CUSTOMER = 'customer';

    /** Nothing credits the order, so it was recorded with no opportunity. */
    public const OUTCOME_UNREFERRED = 'unreferred';

    /** The order could not be recorded, so it was dropped. */
    public const OUTCOME_DROPPED = 'dropped';

    /** A claim, another sweep or a refund settled the order first. Nothing was recorded here. */
    public const OUTCOME_SETTLED_ELSEWHERE = 'settled_elsewhere';

    /** Settling failed. The order stays held and the next sweep tries again. */
    public const OUTCOME_FAILED = 'failed';

    /** Held orders read per query. */
    private const BATCH_SIZE = 100;

    /** The most held orders one sweep settles for one org. The rest wait for the next sweep. */
    private const MAX_PER_SWEEP = 1000;

    /** The sale was recorded by another request while this one recorded it. Undo this one's writes. */
    private const LOST_RACE = 'lost_race';

    /** No program took the sale, so nothing was recorded. Undo this one's writes. */
    private const NOT_RECORDED = 'not_recorded';

    protected InboundBindingTypes $types;

    public function __construct(
        protected StorefrontAttributionService $storefront,
        protected ProductOwnershipService $owners,
        protected CommerceMappingService $commerce,
        protected SaleIngestion $sales,
        protected UnitOfWork $unitOfWork,
        protected EngineGate $engineGate,
        protected PausedIngestQueue $pausedEvents,
        protected LoggerStrategy $logger,
        protected ?OrderCouponService $coupons = null,
        protected ?InboundPropertyScope $scope = null,
        ?InboundBindingTypes $types = null
    ) {
        // Without the shared types, records are kept under the plain type, as before Properties.
        $this->types = $types ?? new InboundBindingTypes(new InboundPropertyContext());
    }

    /**
     * Settles the current org's held orders whose hold has ended.
     *
     * @return array<string, string> The outcome for each order settled, keyed by `{source}:{order id}`, and by `{source}:{order id}@property:{id}` for a second order of the same number. Empty while the engine is paused or paused events still wait to replay.
     */
    public function settleExpired(): array
    {
        if (!$this->engineGate->isOpen() || $this->pausedEventsWaiting()) {
            return [];
        }

        $outcomes = [];
        $afterId = 0;

        while (count($outcomes) < self::MAX_PER_SWEEP) {
            try {
                $batch = $this->storefront->expiredHeldOrders($afterId, self::BATCH_SIZE);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);

                break;
            }

            foreach ($batch as $held) {
                $afterId = max($afterId, $held->getId());
                $key = $held->getSourceSlug() . ':' . $held->getExternalId();

                // Two Properties can hold the same order number. The second
                // is told apart by its Property.
                if (isset($outcomes[$key])) {
                    $key .= '@property:' . ($held->getPropertyId() ?? 0);
                }

                $outcomes[$key] = $this->settle($held);
            }

            if (count($batch) < self::BATCH_SIZE) {
                break;
            }
        }

        return $outcomes;
    }

    /**
     * Whether the org has paused events still to replay, any of which could be a claim. Unreadable counts as yes.
     */
    protected function pausedEventsWaiting(): bool
    {
        try {
            return $this->pausedEvents->hasWaiting();
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return true;
        }
    }

    /**
     * Settles one held order in a unit of work of its own.
     *
     * @return string One of the OUTCOME_ constants.
     */
    protected function settle(InboundHeldOrder $held): string
    {
        // The order is settled as the Property's activity, whichever Property
        // the sweep is at, so what it writes carries that Property.
        if ($this->scope !== null) {
            return $this->scope->run($held->getPropertyId(), fn(): string => $this->settleInScope($held));
        }

        return $this->settleInScope($held);
    }

    /**
     * @return string One of the OUTCOME_ constants.
     */
    protected function settleInScope(InboundHeldOrder $held): string
    {
        try {
            $outcome = $this->unitOfWork->run(
                fn(): string => $this->settleWithinUnit($held),
                fn(string $outcome): bool => $outcome !== self::LOST_RACE && $outcome !== self::NOT_RECORDED
            );
        } catch (Throwable $e) {
            $this->logger->error(
                'Could not settle the expired held order ' . $held->getSourceSlug() . ' ' . $held->getExternalId()
                . '. It stays held and the next sweep tries again: ' . $e->getMessage()
            );

            return self::OUTCOME_FAILED;
        }

        if ($outcome !== self::LOST_RACE && $outcome !== self::NOT_RECORDED) {
            return $outcome;
        }

        // The unit was undone, its hold on the row with it. The order needs
        // no more settling either way, so the row goes.
        try {
            $this->storefront->drop($held);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return $outcome === self::LOST_RACE ? self::OUTCOME_SETTLED_ELSEWHERE : self::OUTCOME_DROPPED;
    }

    /**
     * @return string One of the OUTCOME_ constants, LOST_RACE, or NOT_RECORDED.
     * @throws DatastoreErrorException
     */
    protected function settleWithinUnit(InboundHeldOrder $held): string
    {
        if (!$this->storefront->isStillHeld($held)) {
            return self::OUTCOME_SETTLED_ELSEWHERE;
        }

        // Take the row first. A claim releasing it at this moment holds it
        // until the claim commits, and the delete waits for that, so the
        // look below sees the sale the claim recorded.
        $this->storefront->drop($held);

        $slug = $held->getSourceSlug();

        if ($this->commerce->orderMappingExists($held->getExternalId(), $this->types->order($slug))) {
            return self::OUTCOME_SETTLED_ELSEWHERE;
        }

        $claimedFor = $this->standingClaim($held);

        if ($claimedFor !== null) {
            return $this->creditClaim($held, $claimedFor);
        }

        $customerOpportunity = $this->returningCustomer($held);

        if ($customerOpportunity !== null) {
            return $this->creditCustomer($held, $customerOpportunity);
        }

        return $this->recordForOwners($held);
    }

    /**
     * The opportunity the order's customer is mapped to, if they bought through Siren before.
     */
    protected function returningCustomer(InboundHeldOrder $held): ?int
    {
        if ($held->getCustomerId() === null) {
            return null;
        }

        return $this->commerce->findOpportunityForCustomer($held->getCustomerId(), $this->types->customer($held->getSourceSlug()));
    }

    /**
     * Credits the order to the returning customer's opportunity, as a sale with a tracking id would be.
     *
     * @see \Siren\Inbound\Service\Sources\GenericCommerceSource::mapSale()
     */
    protected function creditCustomer(InboundHeldOrder $held, int $opportunityId): string
    {
        $lines = $this->owners->withOwners($this->types->source($held->getSourceSlug()), $this->heldLines($held));

        if (SaleLineLimits::problemWith($lines) !== null) {
            return self::OUTCOME_DROPPED;
        }

        $result = $this->ingest($this->saleOf($held, $opportunityId, $lines), $held->getCouponCodes());

        switch ($result['status']) {
            case SaleIngestion::STATUS_DUPLICATE:
                return self::LOST_RACE;
            case SaleIngestion::STATUS_CREATED:
            case SaleIngestion::STATUS_RECORDED:
                return self::OUTCOME_CUSTOMER;
            default:
                return self::NOT_RECORDED;
        }
    }

    /**
     * The lines the webhook stored when it held the order, or one line for its total when it stored none.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function heldLines(InboundHeldOrder $held): array
    {
        return $held->getOrderLines() ?? $this->commerce->buildOrderDetails($held->getAmount(), (string) $held->getCurrency());
    }

    /**
     * The opportunity a claim that already stands names for the order, if any.
     */
    protected function standingClaim(InboundHeldOrder $held): ?int
    {
        if ($held->getClaimAmount() === null || $held->getClaimCurrency() === null) {
            return null;
        }

        return $this->storefront->findClaim(
            $held->getSourceSlug(),
            $held->getExternalId(),
            $held->getClaimAmount(),
            $held->getClaimCurrency()
        );
    }

    /**
     * Credits the order to a claim that stood, the way the claim endpoint credits a held order.
     *
     * @see \Siren\Inbound\Service\Rest\RecordStorefrontOrderClaim::credit()
     */
    protected function creditClaim(InboundHeldOrder $held, int $opportunityId): string
    {
        $slug = $held->getSourceSlug();
        $lines = $this->owners->withOwners($this->types->source($slug), $this->heldLines($held));

        if (SaleLineLimits::problemWith($lines) !== null) {
            return self::OUTCOME_DROPPED;
        }

        if ($held->getCustomerId() !== null) {
            $this->commerce->rememberCustomerOpportunity($held->getCustomerId(), $opportunityId, $this->types->customer($slug));
        }

        $result = $this->ingest($this->saleOf($held, $opportunityId, $lines), $held->getCouponCodes());

        return $result['status'] === SaleIngestion::STATUS_DUPLICATE ? self::LOST_RACE : self::OUTCOME_CLAIM;
    }

    /**
     * Records the order for a collaborator's coupon it used, or for its product owners, when it would pay one.
     */
    protected function recordForOwners(InboundHeldOrder $held): string
    {
        $coupons = $this->coupons;
        $codes = $coupons === null ? [] : $coupons->collaboratorCodes($held->getCouponCodes(), $held->getSourceSlug());
        $lines = $this->owners->withOwners($this->types->source($held->getSourceSlug()), $this->heldLines($held));

        if (SaleLineLimits::problemWith($lines) !== null) {
            return self::OUTCOME_DROPPED;
        }

        if ($coupons !== null && $codes !== []) {
            return $this->recordForCoupon($held, $lines, $codes, $coupons);
        }

        // An order held before held orders kept their lines names no product,
        // so no owner can be paid on it.
        $paysAnOwner = $held->getOrderLines() !== null && $this->owners->paysAnOwner($lines);
        $opportunityId = $paysAnOwner ? $this->owners->openOpportunity() : null;

        $result = $this->sales->ingest($this->saleOf($held, $opportunityId, $lines));

        switch ($result['status']) {
            case SaleIngestion::STATUS_CREATED:
            case SaleIngestion::STATUS_RECORDED:
                return $paysAnOwner ? self::OUTCOME_OWNERS : self::OUTCOME_UNREFERRED;
            case SaleIngestion::STATUS_DUPLICATE:
                return self::LOST_RACE;
            default:
                return self::NOT_RECORDED;
        }
    }

    /**
     * Records the order on a fresh opportunity, with the collaborators' coupon codes raised on it.
     *
     * The customer is remembered on it, as the webhook remembers a customer
     * whose order a coupon credited straight away.
     *
     * @param array<int, array<string, mixed>> $lines
     * @param string[] $codes Codes that are an active collaborator's coupon.
     */
    protected function recordForCoupon(InboundHeldOrder $held, array $lines, array $codes, OrderCouponService $coupons): string
    {
        $opportunityId = $coupons->openOpportunity()->getId();

        if ($held->getCustomerId() !== null) {
            $this->commerce->rememberCustomerOpportunity($held->getCustomerId(), $opportunityId, $this->types->customer($held->getSourceSlug()));
        }

        $result = $coupons->ingest($this->saleOf($held, $opportunityId, $lines), $codes, $held->getSourceSlug(), true);

        switch ($result['status']) {
            case SaleIngestion::STATUS_CREATED:
            case SaleIngestion::STATUS_RECORDED:
                return self::OUTCOME_COUPON;
            case SaleIngestion::STATUS_DUPLICATE:
                return self::LOST_RACE;
            default:
                return self::NOT_RECORDED;
        }
    }

    /**
     * Records a sale, raising the held order's coupon codes on its opportunity first.
     *
     * @param string[] $codes
     * @return array<string, mixed> The sale ingestion answer.
     */
    protected function ingest(SaleTriggered $sale, array $codes): array
    {
        return $this->coupons === null || $codes === []
            ? $this->sales->ingest($sale)
            : $this->coupons->ingest($sale, $codes, $sale->getSource());
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     */
    protected function saleOf(InboundHeldOrder $held, ?int $opportunityId, array $lines): SaleTriggered
    {
        $slug = $held->getSourceSlug();

        return new SaleTriggered($opportunityId, $lines, $slug, $held->getExternalId(), $this->types->order($slug));
    }
}

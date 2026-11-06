<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Commerce\Events\CouponApplied;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Conversions\Core\Services\CouponSaleAnswer;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Engagements\Core\Interfaces\CouponCodeLocator;
use Siren\Events\Core\Services\ForwardedCouponAttribution;
use Siren\Inbound\Core\Models\OrderCouponCodes;
use Siren\Inbound\Core\Support\JsonPathReader;
use Siren\Inbound\Core\Support\StoreCouponAlias;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;

/**
 * The coupon codes an order from Stripe, Shopify or another inbound source
 * used, raised as coupon uses the way WordPress raises them.
 *
 * On WordPress, WooCommerce and EDD raise {@see CouponApplied} for every
 * coupon a shopper applies, on the shopper's opportunity, and the "Coupon
 * code used" trigger engages the collaborator a merchant bound the code to.
 * The order that follows is then credited to that collaborator as any
 * referral is. An inbound source learns about the coupon from the paid
 * order, so it raises the same event for each of the order's codes, on the
 * sale's opportunity, just before the sale.
 *
 * A store owns its coupon codes, and the same code can exist in two stores.
 * Every lookup here runs for the order's store ({@see InboundCouponStore}),
 * so SAVE10 on a Shopify order finds only the alias bound for Shopify's
 * SAVE10 ({@see StoreCouponAlias}), or one Cloud created for every store. The
 * code is upper-cased, as WooCommerce and EDD raise it. Lookups ignore case
 * either way.
 *
 * An order that names no opportunity is credited to a collaborator's coupon
 * the way a connected site's sale is ({@see ForwardedCouponAttribution}):
 * when one of its codes is an active collaborator's coupon, a new opportunity
 * is opened and only those codes are raised on it.
 *
 * Coupon uses are kept only with the sale they came with
 * ({@see self::ingest()}), so a repeat delivery never engages anyone twice.
 */
class OrderCouponService
{
    /** The most discounts read from one order. A real order carries a handful. */
    public const MAX_CODES = 20;

    public function __construct(
        protected JsonPathReader $reader,
        protected CouponCodeLocator $aliases,
        protected ForwardedCouponAttribution $attribution,
        protected OpportunityCreateOrUpdateService $opportunities,
        protected EventStrategy $events,
        protected SaleIngestion $sales,
        protected UnitOfWork $unitOfWork,
        protected InboundCouponStore $store
    ) {
    }

    /**
     * The codes an order used, one per discount, upper-cased, each once.
     *
     * A discount named more than one way is named by the first of its names
     * a collaborator holds for this store, or by its first name when nobody
     * holds one.
     *
     * @param OrderCouponCodes $paths Where the discounts sit.
     * @param array<string, mixed> $data The payload root.
     * @param string $store The store the order came from, its inbound source slug.
     * @return string[]
     */
    public function codesIn(OrderCouponCodes $paths, array $data, string $store): array
    {
        $entries = $this->reader->get($data, $paths->getListPath());

        if (!is_array($entries)) {
            return [];
        }

        $codes = [];

        foreach (array_slice(array_values($entries), 0, self::MAX_CODES) as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $code = $this->codeOf($entry, $paths->getCodePaths(), $store);

            if ($code !== null && !in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * The codes, among those given, that are an active collaborator's coupon in this store.
     *
     * @param string[] $codes
     * @param string $store The store the order came from.
     * @return string[]
     */
    public function collaboratorCodes(array $codes, string $store): array
    {
        return $this->store->runFor($store, fn(): array => $this->attribution->collaboratorCodes($codes));
    }

    /**
     * The opportunity with this id, or null when there is none.
     */
    public function opportunity(int $opportunityId): ?Opportunity
    {
        return $this->opportunities->getOpportunity($opportunityId);
    }

    /**
     * Opens an opportunity for an order that names none, so a coupon can engage its collaborator on it.
     */
    public function openOpportunity(): Opportunity
    {
        return $this->opportunities->createOrUpdateOpportunity(null);
    }

    /**
     * The coupon uses to raise for these codes on an opportunity, each naming
     * the store the order came from when this runs for one.
     *
     * @param string[] $codes
     * @return CouponApplied[]
     */
    public function usesOn(array $codes, Opportunity $opportunity): array
    {
        $store = $this->store->current();

        return array_map(fn(string $code): CouponApplied => new CouponApplied($code, $opportunity, $store), array_values($codes));
    }

    /**
     * Raises each code on the sale's opportunity, for the store, then records the sale.
     *
     * The coupon uses are kept only when they belong to a sale this call
     * recorded. When another delivery recorded the order first, they are
     * undone with the rest of this call's writes, because that delivery
     * raised them already. When the opportunity was opened for the coupon,
     * they are also undone when nothing was recorded, so an order no program
     * takes leaves no opportunity or engagement behind (see
     * {@see CouponSaleAnswer}).
     *
     * @param SaleTriggered $sale The sale.
     * @param string[] $codes The codes to raise on its opportunity.
     * @param string $store The store the order came from.
     * @param bool $openedForCoupon Whether the opportunity was opened for these codes, inside the caller's unit of work.
     * @return array<string, mixed> The sale ingestion answer.
     */
    public function ingest(SaleTriggered $sale, array $codes, string $store, bool $openedForCoupon = false): array
    {
        if ($codes === []) {
            return $this->sales->ingest($sale);
        }

        // The sale carries its codes, so Siren links it to their uses.
        $sale = $sale->withCouponCodes($codes);

        return $this->unitOfWork->run(
            fn(): array => $this->store->runFor($store, function () use ($sale, $codes, $openedForCoupon): array {
                $opportunityId = $sale->getOpportunityId();
                $opportunity = $opportunityId === null ? null : $this->opportunity($opportunityId);

                if ($opportunity !== null) {
                    foreach ($this->usesOn($codes, $opportunity) as $use) {
                        $this->events->broadcast($use);
                    }
                }

                $answer = $this->sales->ingest($sale);

                // An opportunity opened for the coupon stays only with a sale a program takes.
                return $openedForCoupon ? CouponSaleAnswer::afterCouponWrites($answer) : $answer;
            }),
            fn(array $answer): bool => self::keepsCouponUses($answer['status'], $openedForCoupon)
        );
    }

    /**
     * Whether coupon uses raised with a sale are kept, given what sale ingestion answered.
     *
     * @param string|null $status The sale ingestion status.
     * @param bool $openedForCoupon Whether the sale's opportunity was opened for the coupon.
     */
    public static function keepsCouponUses(?string $status, bool $openedForCoupon): bool
    {
        if ($status === SaleIngestion::STATUS_DUPLICATE) {
            return false;
        }

        return !$openedForCoupon
            || in_array($status, [SaleIngestion::STATUS_CREATED, SaleIngestion::STATUS_RECORDED], true);
    }

    /**
     * The name one discount goes by.
     *
     * @param array<string, mixed> $entry One discount.
     * @param string[] $paths The paths that name it, best first.
     * @param string $store The store the order came from.
     */
    protected function codeOf(array $entry, array $paths, string $store): ?string
    {
        $names = [];

        foreach ($paths as $path) {
            $value = $this->reader->get($entry, $path);

            if (!is_string($value)) {
                continue;
            }

            $name = StoreCouponAlias::normalize($value);

            if ($name === '' || strlen($name) > Alias::CODE_LENGTH || in_array($name, $names, true)) {
                continue;
            }

            $names[] = $name;
        }

        foreach ($names as $name) {
            if ($this->store->runFor($store, fn(): ?int => $this->aliases->setAlias($name)->getCollaboratorId()) !== null) {
                return $name;
            }
        }

        return $names[0] ?? null;
    }
}

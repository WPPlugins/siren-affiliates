<?php

namespace Siren\Inbound\Service\Sources;

use Siren\Commerce\Events\ProductCreated;
use Siren\Commerce\Events\ProductDeleted;
use Siren\Commerce\Events\ProductUpdated;
use Siren\Commerce\Models\StoreProduct;
use Siren\Inbound\Core\Models\ProductRecordMapping;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Commerce\Events\CouponCreated;
use Siren\Commerce\Events\CouponUpdated;
use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Events\PartialRefundReceived;
use Siren\Commerce\Models\StoreCoupon;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Inbound\Core\Models\PayloadAmount;
use Siren\Inbound\Core\Models\RefundCoverage;
use Siren\Commerce\Models\RefundedLine;
use Siren\Commerce\Models\RefundDetails;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Commerce\Models\CustomerFact;
use Siren\Customers\Service\Services\CustomerEmailHasher;
use Siren\Inbound\Core\Interfaces\ReportsDeliveries;
use Siren\Inbound\Core\Models\StoreIdentity;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Extensions\Core\Enums\Features;
use Siren\Inbound\Core\Interfaces\HasProductIdFormat;
use Siren\Inbound\Core\Interfaces\HasSupportedFeatures;
use Siren\Inbound\Core\Interfaces\InboundSourceStrategy;
use Siren\Inbound\Core\Interfaces\SupportsStorefrontVisits;
use Siren\Inbound\Core\Interfaces\SupportsTestMode;
use Siren\Inbound\Core\Models\InboundHeldOrder;
use Siren\Inbound\Core\Models\InboundTestPreview;
use Siren\Inbound\Core\Models\OutcomeMapping;
use Siren\Inbound\Core\Models\InboundWebhookResult;
use Siren\Inbound\Core\Models\RecordedOrder;
use Siren\Inbound\Core\Models\RefundAssessment;
use Siren\Inbound\Core\Models\SourceDefinition;
use Siren\Inbound\Core\Models\StoreCouponPaths;
use Siren\Inbound\Core\Models\StorefrontAttribution;
use Siren\Inbound\Core\Support\JsonPathReader;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Services\InboundBindingTypes;
use Siren\Inbound\Service\Services\OrderCouponService;
use Siren\Inbound\Service\Services\OrderLinesBuilder;
use Siren\Inbound\Service\Services\PendingOrderAliasService;
use Siren\Inbound\Service\Services\PendingRefundService;
use Siren\Inbound\Core\Interfaces\ReplaysEarlyRefunds;
use Siren\Inbound\Service\Services\PayloadAmountReader;
use Siren\Inbound\Service\Services\ProductOwnershipService;
use Siren\Inbound\Service\Services\RefundCoverageResolver;
use Siren\Inbound\Service\Services\StorefrontAttributionService;
use Siren\Inbound\Service\Signature\SignatureVerifierFactory;
use Siren\Mappings\Core\Enums\ProductIdFormat;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Validations\Core\SaleLineLimits;

/**
 * A configuration-driven inbound source: one {@see SourceDefinition} in, the
 * full Stripe-equivalent commerce behaviour out.
 *
 * This is the generalization of the original bespoke Stripe strategy. It reads
 * the event type (from a body path or a header), finds the matching
 * {@see OutcomeMapping}, checks its guards, and drives the shared
 * {@see CommerceMappingService} from the mapping's field paths to produce a
 * sale, renewal, or refund. Signature verification is delegated to the verifier
 * resolved from the definition's {@see \Siren\Inbound\Core\Models\SignatureScheme}.
 *
 * Every non-actionable payload — unknown type, failed guard, missing external
 * id, duplicate delivery, missing attribution, unresolvable refund — maps to an
 * ignored (2xx) result. Sources never throw: platforms retry on non-2xx.
 *
 * A sale or renewal mapping that declares an order breakdown is recorded as
 * typed lines (products, discount, shipping, tax), the way WooCommerce
 * orders are on WordPress, so programs leave shipping and tax out by default.
 * A refund mapping that declares refund coverage reverses the sale only when
 * the refund covers the whole order. A partial refund raises
 * {@see PartialRefundReceived}, which records the refund on the transaction
 * as refund lines and recalculates the rewards that were not paid out.
 *
 * The order and customer mapping external types are derived from the slug
 * (`{slug}_order`, `{slug}_customer`), matching the historical Stripe values
 * (`stripe_order`, `stripe_customer`) exactly, so existing mappings still line up.
 *
 * When the definition names a live-mode path, the source also supports test
 * mode: {@see self::isLiveMode()} reads the flag, and {@see self::previewTestEvent()}
 * walks the same steps as {@see self::mapToEvents()} without writing a
 * customer mapping or reading the live order and customer mappings.
 *
 * Product lines carry their owners, the collaborators assigned to the
 * product on the Product owners screen, as WooCommerce lines do on
 * WordPress. An order with no tracking id that sells a product whose owner a
 * program would pay is recorded on a fresh opportunity, so the owners are
 * paid as they are on WordPress. A source that holds such orders for a
 * checkout claim keeps holding them, so a claim can still credit the
 * referring collaborator. When the hold ends unclaimed, the expiry sweep
 * records the order for its owners.
 *
 * Every line carries the order's currency, in upper case, as WooCommerce
 * lines carry the store currency. Amounts are stored in hundredths of the
 * currency's main unit for every currency, as on WordPress, so a ¥10,000
 * order is stored as 1,000,000 JPY.
 *
 * An order with no tracking id from a customer who already bought through
 * Siren is credited to the opportunity that customer is mapped to, the way
 * WordPress finds a returning buyer from their account when the cookie is
 * gone. The engine then decides what that sale earns: a program whose
 * engagement already converted pays nothing more, and a lifetime program
 * pays again. A source that holds orders for a checkout claim holds this
 * order too, because a claim names a newer referral, as a cookie does on
 * WordPress. The expiry sweep falls back to the customer when no claim came.
 *
 * A sale that starts a subscription is remembered under the subscription
 * id. A renewal of that subscription then raises {@see RenewalTriggered}
 * against the sale's transaction, as a WooCommerce Subscriptions renewal
 * does on WordPress, so the programs that list renewals pay on it.
 *
 * A sale mapping that says where the order's coupon codes sit raises each
 * code as a coupon use on the sale's opportunity, just before the sale, as
 * WooCommerce and EDD raise a coupon applied at checkout on WordPress. So a
 * program that engages on "Coupon code used" credits the collaborator the
 * merchant bound the code to. Codes are looked up for this source's store
 * ({@see \Siren\Inbound\Core\Support\StoreCouponAlias}), since the same
 * code can exist in another store and be bound to someone else there. An order with no tracking id, no claim and no
 * returning customer is recorded on a fresh opportunity when one of its codes
 * is an active collaborator's coupon, as a connected site's sale is. A held
 * order keeps its codes, so the claim or the expiry sweep raises them.
 *
 * @see \Siren\Inbound\Service\Services\ProductOwnershipService
 * @see \Siren\Inbound\Service\Services\OrderCouponService
 * @see \Siren\Inbound\Service\Services\HeldOrderExpiryService
 *
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSourceFactory
 * @see \Siren\Inbound\Service\Definitions\StripeSourceDefinition
 * @see \Siren\Inbound\Service\Definitions\ShopifySourceDefinition
 */
class GenericCommerceSource implements InboundSourceStrategy, SupportsTestMode, SupportsStorefrontVisits, HasProductIdFormat, HasSupportedFeatures, ReplaysEarlyRefunds, ReportsDeliveries
{
    protected SourceDefinition $definition;
    protected CommerceMappingService $commerce;
    protected SignatureVerifierFactory $verifiers;
    protected JsonPathReader $reader;
    protected ?StorefrontAttributionService $storefront;
    protected OrderLinesBuilder $lines;
    protected RefundCoverageResolver $refunds;
    protected PayloadAmountReader $amounts;
    protected ?ProductOwnershipService $owners;
    protected ?OrderCouponService $coupons;

    /**
     * @param SourceDefinition $definition The integration recipe.
     * @param CommerceMappingService $commerce The shared commerce engine.
     * @param SignatureVerifierFactory $verifiers Signature verifiers by scheme.
     * @param JsonPathReader $reader The payload path reader.
     * @param StorefrontAttributionService|null $storefront The order-claim and landing-page carriers, for definitions with a storefront. Without it only the cart attribute attributes a sale.
     * @param OrderLinesBuilder|null $lines Splits an order into typed lines. Built from the reader and engine when not given.
     * @param RefundCoverageResolver|null $refunds Tells a whole refund from a partial one. Built from the reader and engine when not given.
     * @param ProductOwnershipService|null $owners Who owns the products an order sold. Without it no line carries owners and an unreferred order is never recorded.
     * @param OrderCouponService|null $coupons Raises the order's coupon codes. Without it no coupon use is raised.
     * @param PendingOrderAliasService|null $pendingAliases Keeps an alias that arrived before its order. Without it such an alias is ignored.
     * @param PendingRefundService|null $pendingRefunds Keeps a refund that arrived before its order. Without it such a refund is ignored.
     */
    protected InboundBindingTypes $types;

    public function __construct(
        SourceDefinition                $definition,
        CommerceMappingService          $commerce,
        SignatureVerifierFactory        $verifiers,
        JsonPathReader                  $reader,
        ?StorefrontAttributionService   $storefront = null,
        ?OrderLinesBuilder              $lines = null,
        ?RefundCoverageResolver         $refunds = null,
        ?ProductOwnershipService        $owners = null,
        ?OrderCouponService             $coupons = null,
        ?InboundBindingTypes            $types = null,
        protected ?OpportunityDatastore $opportunities = null,
        protected ?CustomerEmailHasher $customerEmails = null,
        protected ?PendingOrderAliasService $pendingAliases = null,
        protected ?PendingRefundService $pendingRefunds = null
    ) {
        // Without the shared types (a source built by hand) records are kept
        // under the plain type, as they were before Properties.
        $this->types = $types ?? new InboundBindingTypes(new InboundPropertyContext());
        $this->coupons = $coupons;
        $this->owners = $owners;
        $amounts = new PayloadAmountReader($reader, $commerce);
        $this->amounts = $amounts;
        $this->lines = $lines ?? new OrderLinesBuilder($reader, $amounts, $commerce);
        $this->refunds = $refunds ?? new RefundCoverageResolver($reader, $amounts);
        $this->storefront = $storefront;
        $this->definition = $definition;
        $this->commerce = $commerce;
        $this->verifiers = $verifiers;
        $this->reader = $reader;
    }

    /**
     * @inheritDoc
     *
     * Generic sources carry no static slug — each instance's slug comes from its
     * definition. Registration keys on {@see self::getInstanceSlug()} instead.
     *
     * @see \Siren\CustomEvents\Service\Factories\CustomEventFactory::getSlug()
     *      For the same instance-slug pattern on the event-factory registry.
     */
    public static function getSlug(): string
    {
        return '';
    }

    /**
     * Gets the slug for this instance, taken from its definition.
     *
     * @return string
     */
    public function getInstanceSlug(): string
    {
        return $this->definition->getSlug();
    }

    /**
     * The shape of the platform's product ids, as the definition says.
     */
    public function getProductIdFormat(): ProductIdFormat
    {
        return $this->definition->getProductIdFormat();
    }

    /** @inheritDoc */
    public function verifySignature(Request $request, string $signingSecret): bool
    {
        $scheme = $this->definition->getSignatureScheme();

        return $this->verifiers->forScheme($scheme)->verify($request, $signingSecret, $scheme);
    }

    /** @inheritDoc */
    public function mapToEvents(Request $request): InboundWebhookResult
    {
        $body = $request->getParams();

        $type = $this->resolveEventType($request, $body);

        if ($type === null) {
            return InboundWebhookResult::ignored('No event type on inbound payload.');
        }

        $productMapping = $this->definition->productMappingFor($type);

        if ($productMapping !== null) {
            $data = $this->resolveDataRoot($body);

            return is_array($data)
                ? $this->mapProductChange($productMapping, $data)
                : InboundWebhookResult::ignored('Malformed inbound payload.');
        }

        $mapping = $this->definition->mappingFor($type);

        if ($mapping === null) {
            return InboundWebhookResult::ignored('Unhandled event type: ' . $type);
        }

        $data = $this->resolveDataRoot($body);

        if (!is_array($data)) {
            return InboundWebhookResult::ignored('Malformed inbound payload.');
        }

        if (!$this->guardsPass($mapping, $data)) {
            return InboundWebhookResult::ignored('Event guard not satisfied for ' . $type . '.');
        }

        switch ($mapping->getOutcome()) {
            case OutcomeMapping::OUTCOME_SALE:
                return $this->identifyCustomer($this->mapSale($mapping, $data), $mapping, $data);
            case OutcomeMapping::OUTCOME_RENEWAL:
                return $this->identifyCustomer($this->mapRenewal($mapping, $data), $mapping, $data);
            case OutcomeMapping::OUTCOME_REFUND:
                return $this->mapRefund($mapping, $data);
            case OutcomeMapping::OUTCOME_ALIAS:
                return $this->mapAlias($mapping, $data);
            case OutcomeMapping::OUTCOME_COUPON:
                return $this->mapStoreCoupon($mapping, $data, $body);
            default:
                return InboundWebhookResult::ignored('Unsupported outcome: ' . $mapping->getOutcome() . '.');
        }
    }

    /**
     * Turns a store's product change into a Commerce product event, at the
     * Property the connection belongs to. Siren's product records take it
     * from there.
     *
     * @param array<string, mixed> $data
     */
    protected function mapProductChange(ProductRecordMapping $mapping, array $data): InboundWebhookResult
    {
        $id = $this->reader->get($data, $mapping->idPath);
        $id = is_int($id) || is_float($id) ? (string) (int) $id : $id;

        if (!is_string($id) || trim($id) === '') {
            return InboundWebhookResult::ignored('Product change carries no product id.');
        }

        $propertyId = $this->types->propertyId() ?? 0;
        $changedAt = $mapping->changedAtPath === null ? null : self::timeOf($this->reader->get($data, $mapping->changedAtPath));

        // A test-mode product is kept under the source's test integration, apart from the live ones.
        $integration = $this->types->integration($this->definition->getSlug());

        if ($mapping->change === ProductRecordMapping::DELETED) {
            return InboundWebhookResult::withEvents(new ProductDeleted($propertyId, $integration, trim($id), $changedAt));
        }

        $name = '';
        foreach ($mapping->namePaths as $path) {
            $value = $this->reader->get($data, $path);

            if (is_string($value) && trim($value) !== '') {
                $name = trim($value);
                break;
            }
        }

        $offered = $mapping->offeredPath === null || in_array($this->reader->get($data, $mapping->offeredPath), $mapping->offeredValues, true);
        $product = new StoreProduct($integration, trim($id), $name, $this->skuOf($mapping, $data), $offered, $changedAt);

        return InboundWebhookResult::withEvents(
            $mapping->change === ProductRecordMapping::CREATED ? new ProductCreated($propertyId, $product) : new ProductUpdated($propertyId, $product)
        );
    }

    /**
     * The product's SKU when it has exactly one: the field itself, or the
     * one variant's when the SKU sits on variants.
     *
     * @param array<string, mixed> $data
     */
    protected function skuOf(ProductRecordMapping $mapping, array $data): string
    {
        if ($mapping->skuPath === null) {
            return '';
        }

        if ($mapping->skuListPath === null) {
            $sku = $this->reader->get($data, $mapping->skuPath);

            return is_string($sku) ? trim($sku) : '';
        }

        $variants = $this->reader->get($data, $mapping->skuListPath);

        if (!is_array($variants) || count($variants) !== 1) {
            return '';
        }

        $only = reset($variants);
        $sku = is_array($only) ? $this->reader->get($only, $mapping->skuPath) : null;

        return is_string($sku) ? trim($sku) : '';
    }

    /**
     * A platform's time: a Unix time, or a date with its zone.
     *
     * @param mixed $value
     */
    protected static function timeOf($value): ?\DateTimeImmutable
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (new \DateTimeImmutable())->setTimestamp((int) $value);
        }

        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            return null;
        }
    }

    /** @inheritDoc */
    public function getStorefront(): ?StorefrontAttribution
    {
        return $this->definition->getStorefront();
    }

    /** @inheritDoc */
    public function getStorefrontAttribute(): ?string
    {
        $storefront = $this->definition->getStorefront();

        return $storefront === null ? null : $storefront->getAttribute();
    }

    /** @inheritDoc */
    public function supportsTestMode(): bool
    {
        return $this->definition->getLiveModePath() !== null;
    }

    /** @inheritDoc */
    public function isLiveMode(Request $request): ?bool
    {
        $path = $this->definition->getLiveModePath();

        if ($path === null) {
            return null;
        }

        $value = $this->reader->get($request->getParams(), $path);

        return is_bool($value) ? $value : null;
    }

    /**
     * @inheritDoc
     *
     * The same steps as {@see self::mapToEvents()}, read-only. The duplicate
     * check and the renewal's customer lookup are left to the caller, which
     * keeps its own record of earlier test events.
     */
    public function previewTestEvent(Request $request): InboundTestPreview
    {
        $body = $request->getParams();
        $eventId = $this->resolveEventId($body);
        $type = $this->resolveEventType($request, $body);

        if ($type === null) {
            return InboundTestPreview::ignored('No event type on inbound payload.', $eventId);
        }

        $productMapping = $this->definition->productMappingFor($type);

        if ($productMapping !== null) {
            $data = $this->resolveDataRoot($body);
            $id = is_array($data) ? $this->reader->get($data, $productMapping->idPath) : null;
            $id = is_int($id) || is_float($id) ? (string) (int) $id : $id;

            return new InboundTestPreview(
                InboundTestPreview::OUTCOME_PRODUCT,
                $eventId,
                $type,
                $productMapping->change === ProductRecordMapping::DELETED
                    ? 'Marks the test product as removed in Products.'
                    : 'Saves the product to Products as a test product, apart from your live products.',
                null,
                null,
                is_string($id) && trim($id) !== '' ? trim($id) : null
            );
        }

        $mapping = $this->definition->mappingFor($type);

        if ($mapping === null) {
            return InboundTestPreview::ignored('Unhandled event type: ' . $type, $eventId, $type);
        }

        $data = $this->resolveDataRoot($body);

        if (!is_array($data)) {
            return InboundTestPreview::ignored('Malformed inbound payload.', $eventId, $type);
        }

        if (!$this->guardsPass($mapping, $data)) {
            return InboundTestPreview::ignored('Event guard not satisfied for ' . $type . '.', $eventId, $type);
        }

        if ($mapping->getOutcome() === OutcomeMapping::OUTCOME_REFUND) {
            $candidates = [];

            foreach ($mapping->getExternalIdPaths() as $path) {
                $candidate = $this->commerce->firstStringValue($data, [$path]);

                if ($candidate !== null) {
                    $candidates[] = $candidate;
                }
            }

            return new InboundTestPreview(
                InboundTestPreview::OUTCOME_REFUND,
                $eventId,
                $type,
                $this->previewRefundNote($mapping, $data),
                null,
                null,
                $candidates[0] ?? null,
                null,
                null,
                $candidates
            );
        }

        if ($mapping->getOutcome() === OutcomeMapping::OUTCOME_COUPON) {
            $paths = $mapping->getStoreCoupon();
            $id = $paths === null ? null : $this->reader->get($data, $paths->idPath);

            return new InboundTestPreview(
                InboundTestPreview::OUTCOME_COUPON,
                $eventId,
                $type,
                'Saves the code to Coupon codes as a test code, apart from your live codes.',
                null,
                null,
                is_scalar($id) && trim((string) $id) !== '' ? trim((string) $id) : null
            );
        }

        if (!in_array($mapping->getOutcome(), [OutcomeMapping::OUTCOME_SALE, OutcomeMapping::OUTCOME_RENEWAL], true)) {
            return InboundTestPreview::ignored('Unsupported outcome: ' . $mapping->getOutcome() . '.', $eventId, $type);
        }

        $externalId = $this->commerce->firstStringValue($data, $mapping->getExternalIdPaths());
        $customerPath = $mapping->getCustomerIdPath();
        $customerId = $customerPath === null ? null : $this->commerce->firstStringValue($data, [$customerPath]);
        $currencyPath = $mapping->getCurrencyPath();
        $currency = $currencyPath === null ? null : strtolower((string) $this->reader->get($data, $currencyPath, ''));
        $currency = $currency === '' ? null : $currency;
        $amount = $this->resolveValue($mapping, $data);

        $note = null;
        $outcome = $mapping->getOutcome() === OutcomeMapping::OUTCOME_SALE
            ? InboundTestPreview::OUTCOME_SALE
            : InboundTestPreview::OUTCOME_RENEWAL;
        $opportunityId = null;

        if ($externalId === null) {
            $note = 'Payload carries no usable external id.';
            $outcome = InboundTestPreview::OUTCOME_IGNORED;
        } elseif ($outcome === InboundTestPreview::OUTCOME_SALE) {
            $opportunityId = $this->resolveAttribution($mapping, $data);

            if ($opportunityId === null) {
                $note = 'No Siren tracking id on payload.';
                $outcome = InboundTestPreview::OUTCOME_IGNORED;
            }
        }

        return new InboundTestPreview(
            $outcome,
            $eventId,
            $type,
            $note,
            $amount,
            $currency,
            $externalId,
            $customerId,
            $opportunityId
        );
    }

    /**
     * Maps a sale: paid order attributed via the payload's tracking id.
     *
     * @param OutcomeMapping $mapping The sale mapping.
     * @param array<string, mixed> $data The payload root.
     * @return InboundWebhookResult
     */
    protected function mapSale(OutcomeMapping $mapping, array $data): InboundWebhookResult
    {
        $externalId = $this->commerce->firstStringValue($data, $mapping->getExternalIdPaths());

        if ($externalId === null) {
            return InboundWebhookResult::ignored('Payload carries no usable external id.');
        }

        if ($this->commerce->orderMappingExists($externalId, $this->orderExternalType())) {
            return InboundWebhookResult::ignored('Duplicate delivery: sale already recorded for ' . $externalId . '.');
        }

        $codes = $this->couponCodes($mapping, $data);
        $opportunityId = $this->unlessErased($this->resolveAttribution($mapping, $data)
            ?? $this->resolveStorefrontAttribution($externalId, $data));

        if ($opportunityId === null) {
            if ($this->holdForClaim($mapping, $data, $externalId, $codes)) {
                return InboundWebhookResult::ignored('No Siren tracking id on payload. Held for a checkout claim.');
            }

            $opportunityId = $this->returningCustomer($mapping, $data);
        }

        $uses = [];

        if ($opportunityId !== null && $codes !== [] && $this->coupons !== null) {
            $opportunity = $this->coupons->opportunity($opportunityId);

            // A tracking id that names no opportunity attributes nothing. A
            // collaborator's coupon still can, as on a connected site.
            if ($opportunity === null) {
                $opportunityId = null;
            } else {
                $uses = $this->coupons->usesOn($codes, $opportunity);
            }
        }

        if ($opportunityId === null) {
            $credited = $this->couponSale($mapping, $data, $externalId, $codes)
                ?? $this->ownedProductSale($mapping, $data, $externalId);

            if ($credited !== null) {
                return $this->rememberSubscription($credited, $mapping, $data);
            }

            // Not remembered under its subscription. A remembered sale makes a
            // renewal look to it for who earns, and this one credits nobody, so
            // the renewal would skip the customer and the owners who should.
            return $this->unreferredSale($mapping, $data, $externalId)
                ?? InboundWebhookResult::ignored('No Siren tracking id on payload.');
        }

        $this->rememberCustomer($mapping, $data, $opportunityId);

        return $this->rememberSubscription(
            // The sale carries the codes raised with it, so Siren links them to it.
            InboundWebhookResult::withEvents(...array_merge($uses, [$this->buildSale($mapping, $data, $opportunityId, $externalId)->withCouponCodes($uses === [] ? [] : $codes)])),
            $mapping,
            $data
        );
    }

    /**
     * The codes the order used, when the mapping says where they sit.
     *
     * @param OutcomeMapping $mapping The sale mapping.
     * @param array<string, mixed> $data The payload root.
     * @return string[]
     */
    protected function couponCodes(OutcomeMapping $mapping, array $data): array
    {
        $paths = $mapping->getCouponCodes();

        return $paths === null || $this->coupons === null ? [] : $this->coupons->codesIn($paths, $data, $this->types->integration($this->definition->getSlug()));
    }

    /**
     * The sale for an order nobody referred, when one of its codes is an
     * active collaborator's coupon.
     *
     * The order is recorded on a fresh opportunity with those codes raised on
     * it, so the coupon's collaborator is engaged as on a connected site. The
     * customer is remembered on it, as a referred sale's customer is, so
     * their next order finds it. The receiver keeps the opportunity only when
     * the sale is recorded on it.
     *
     * @param OutcomeMapping $mapping The sale mapping.
     * @param array<string, mixed> $data The payload root.
     * @param string $externalId The order external id.
     * @param string[] $codes The codes the order used.
     * @return InboundWebhookResult|null The sale, or null when no code is an active collaborator's coupon.
     */
    protected function couponSale(OutcomeMapping $mapping, array $data, string $externalId, array $codes): ?InboundWebhookResult
    {
        $coupons = $this->coupons;

        if ($coupons === null || $codes === []) {
            return null;
        }

        $collaboratorCodes = $coupons->collaboratorCodes($codes, $this->types->integration($this->definition->getSlug()));

        if ($collaboratorCodes === []) {
            return null;
        }

        $lines = $this->ownedLines($mapping, $data);

        // A sale the receiver would refuse opens nothing.
        if (SaleLineLimits::problemWith($lines) !== null) {
            return null;
        }

        $opportunity = $coupons->openOpportunity();
        $this->rememberCustomer($mapping, $data, $opportunity->getId());

        return InboundWebhookResult::withEvents(...array_merge(
            $coupons->usesOn($collaboratorCodes, $opportunity),
            [$this->saleOf($opportunity->getId(), $lines, $externalId)->withCouponCodes($collaboratorCodes)]
        ))->openedForCoupon();
    }

    /**
     * The opportunity a returning customer is mapped to, for an order that carries no tracking id.
     *
     * @param OutcomeMapping $mapping The sale mapping.
     * @param array<string, mixed> $data The payload root.
     * @return int|null
     */
    protected function returningCustomer(OutcomeMapping $mapping, array $data): ?int
    {
        $customerId = $this->customerId($mapping, $data);

        return $customerId === null
            ? null
            : $this->commerce->findOpportunityForCustomer($customerId, $this->customerExternalType());
    }

    /**
     * Asks for a sale that starts a subscription to be remembered under the subscription id.
     *
     * @param InboundWebhookResult $result The result carrying the sale.
     * @param OutcomeMapping $mapping The sale mapping.
     * @param array<string, mixed> $data The payload root.
     * @return InboundWebhookResult
     */
    protected function rememberSubscription(InboundWebhookResult $result, OutcomeMapping $mapping, array $data): InboundWebhookResult
    {
        $subscriptionId = $this->subscriptionId($mapping, $data);

        return $subscriptionId === null
            ? $result
            : $result->rememberSaleAs($subscriptionId, $this->subscriptionExternalType());
    }

    /**
     * The sale that started the subscription a renewal belongs to, when it was recorded.
     *
     * @param OutcomeMapping $mapping The renewal mapping.
     * @param array<string, mixed> $data The payload root.
     * @return Transaction|null
     */
    protected function subscriptionSale(OutcomeMapping $mapping, array $data): ?Transaction
    {
        $subscriptionId = $this->subscriptionId($mapping, $data);

        return $subscriptionId === null
            ? null
            : $this->commerce->findTransactionByExternalId($subscriptionId, $this->subscriptionExternalType());
    }

    /**
     * @param OutcomeMapping $mapping The mapping.
     * @param array<string, mixed> $data The payload root.
     * @return string|null The subscription id the payload names, if the mapping says where to look.
     */
    protected function subscriptionId(OutcomeMapping $mapping, array $data): ?string
    {
        $paths = $mapping->getSubscriptionIdPaths();

        return $paths === [] ? null : $this->commerce->firstStringValue($data, $paths);
    }

    /**
     * @param OutcomeMapping $mapping The mapping.
     * @param array<string, mixed> $data The payload root.
     * @return string|null The platform customer id, if the mapping says where to look.
     */
    protected function customerId(OutcomeMapping $mapping, array $data): ?string
    {
        $customerPath = $mapping->getCustomerIdPath();

        return $customerPath === null ? null : $this->commerce->firstStringValue($data, [$customerPath]);
    }

    /**
     * Maps a renewal.
     *
     * A renewal of a subscription whose first sale is on record renews that
     * sale: {@see RenewalTriggered} against its transaction, as WordPress
     * raises for a WooCommerce Subscriptions renewal. Otherwise the paid
     * order is a sale attributed via the remembered customer mapping.
     *
     * @param OutcomeMapping $mapping The renewal mapping.
     * @param array<string, mixed> $data The payload root.
     * @return InboundWebhookResult
     */
    protected function mapRenewal(OutcomeMapping $mapping, array $data): InboundWebhookResult
    {
        $externalId = $this->commerce->firstStringValue($data, $mapping->getExternalIdPaths());

        if ($externalId === null) {
            return InboundWebhookResult::ignored('Payload carries no usable external id.');
        }

        if ($this->commerce->orderMappingExists($externalId, $this->orderExternalType())) {
            return InboundWebhookResult::ignored('Duplicate delivery: sale already recorded for ' . $externalId . '.');
        }

        $original = $this->subscriptionSale($mapping, $data);

        if ($original !== null) {
            return InboundWebhookResult::withEvents(new RenewalTriggered(
                $original,
                $this->ownedLines($mapping, $data),
                $externalId,
                $this->orderExternalType()
            ));
        }

        $customerId = $this->customerId($mapping, $data);
        $opportunityId = $customerId === null
            ? null
            : $this->commerce->findOpportunityForCustomer($customerId, $this->customerExternalType());

        if ($opportunityId === null) {
            return $this->ownedProductSale($mapping, $data, $externalId)
                ?? $this->unreferredSale($mapping, $data, $externalId)
                ?? InboundWebhookResult::ignored('No opportunity mapping for customer on renewal.');
        }

        return InboundWebhookResult::withEvents($this->buildSale($mapping, $data, $opportunityId, $externalId));
    }

    /**
     * A store coupon webhook, as Siren's coupon event. The store's id and the
     * code identify the coupon, and the binding code, such as a promo id, is
     * what a sale may name it by.
     *
     * @param array<string, mixed> $data The data root.
     * @param array<string, mixed> $body The whole delivery, for the event's time.
     */
    protected function mapStoreCoupon(OutcomeMapping $mapping, array $data, array $body): InboundWebhookResult
    {
        $paths = $mapping->getStoreCoupon();

        if ($paths === null) {
            return InboundWebhookResult::ignored('No coupon paths for ' . $mapping->getWhenType() . '.');
        }

        $text = fn (?string $path, array $from): string => $path === null || !is_scalar($this->reader->get($from, $path)) ? '' : trim((string) $this->reader->get($from, $path));

        $coupon = new StoreCoupon($text($paths->idPath, $data), $text($paths->codePath, $data), $text($paths->bindingCodePath, $data));

        if ($coupon->platformId === '' && $coupon->code === '') {
            return InboundWebhookResult::ignored('The coupon in ' . $mapping->getWhenType() . ' has no id and no code.');
        }

        $time = $paths->changedAtPath === null ? null : $this->reader->get($body, $paths->changedAtPath);
        $changedAt = is_numeric($time) && (int) $time > 0 ? (new \DateTime())->setTimestamp((int) $time) : null;
        // A test-mode code is kept under the source's test integration, apart from the live ones.
        $integration = $this->types->integration($this->definition->getSlug());

        return InboundWebhookResult::withEvents($paths->change === StoreCouponPaths::CREATED
            ? new CouponCreated($integration, $coupon, $changedAt)
            : new CouponUpdated($integration, $coupon, $changedAt));
    }

    /**
     * Maps a refund: resolves the original transaction by external-id candidate.
     *
     * A refund can arrive before the event that records its order, since
     * platforms do not send events in order. When no transaction, and no
     * held order, is found, the refund is kept, cut down to what this mapping
     * reads, and replayed when the order is recorded
     * ({@see PendingRefundService}). A replay passes the order's type and is
     * never kept again.
     *
     * @param OutcomeMapping $mapping The refund mapping.
     * @param array<string, mixed> $data The payload root.
     * @param string|null $orderType The type the order is recorded under, on a replay. The current one otherwise.
     * @param bool $replay Whether this is a kept refund replayed.
     * @return InboundWebhookResult
     */
    protected function mapRefund(OutcomeMapping $mapping, array $data, ?string $orderType = null, bool $replay = false): InboundWebhookResult
    {
        $orderType ??= $this->orderExternalType();

        foreach ($mapping->getExternalIdPaths() as $path) {
            $candidate = $this->commerce->firstStringValue($data, [$path]);

            if ($candidate === null) {
                continue;
            }

            $transaction = $this->commerce->findTransactionByExternalId($candidate, $orderType);

            if ($transaction === null) {
                continue;
            }

            $coverage = $mapping->getRefundCoverage();

            if ($coverage === null) {
                return InboundWebhookResult::withEvents(new RefundTriggered($transaction));
            }

            $assessment = $this->refunds->assess(
                $coverage,
                $data,
                fn(): ?RecordedOrder => $this->commerce->describeRecordedOrder($transaction)
            );
            $details = $this->refundDetails($coverage, $data, $assessment);

            if ($assessment->isWhole()) {
                return InboundWebhookResult::withEvents(new RefundTriggered($transaction, $details));
            }

            return InboundWebhookResult::withEvents(new PartialRefundReceived(
                $transaction,
                $this->definition->getSlug(),
                $assessment->getRefundedAmount(),
                $assessment->getOrderAmount(),
                $assessment->getReason(),
                $details
            ));
        }

        if ($replay) {
            return InboundWebhookResult::ignored('The order of this kept refund is not on record yet.');
        }

        $held = $this->assessHeldOrder($mapping, $data);

        if ($held !== null && !$held->isWhole()) {
            return InboundWebhookResult::ignored('Partial refund of an order still waiting for its checkout claim. The order stays held, so a claim can still credit it.');
        }

        if ($this->forgetHeldOrder($mapping, $data)) {
            return InboundWebhookResult::ignored('Refunded before any claim credited it. The held order was dropped.');
        }

        return $this->keepEarlyRefund($mapping, $data);
    }

    /**
     * Keeps a refund whose order is not on record, so it is decided once the
     * order is recorded. Most such refunds are of orders Siren never records,
     * such as a charge nobody referred, so the delivery is still answered as
     * handled, and a kept refund whose order never comes is deleted later.
     *
     * @param array<string, mixed> $data
     */
    protected function keepEarlyRefund(OutcomeMapping $mapping, array $data): InboundWebhookResult
    {
        $orderIds = [];

        foreach ($mapping->getExternalIdPaths() as $path) {
            $candidate = $this->commerce->firstStringValue($data, [$path]);

            if ($candidate !== null) {
                $orderIds[$candidate] = $candidate;
            }
        }

        if ($orderIds === [] || $this->pendingRefunds === null) {
            return InboundWebhookResult::ignored('No Siren transaction found for refunded order.');
        }

        $this->pendingRefunds->hold(
            $this->definition->getSlug(),
            $mapping->getWhenType(),
            $this->orderExternalType(),
            array_values($orderIds),
            $mapping,
            $data
        );

        return InboundWebhookResult::ignored('No Siren transaction found for the refunded order yet. The refund is kept until the order is recorded.');
    }

    /** @inheritDoc */
    public function replayRefund(string $eventType, array $data, string $orderType): InboundWebhookResult
    {
        $mapping = $this->definition->mappingFor($eventType);

        if ($mapping === null || $mapping->getOutcome() !== OutcomeMapping::OUTCOME_REFUND) {
            return InboundWebhookResult::ignored('No refund mapping for ' . $eventType . '.');
        }

        return $this->mapRefund($mapping, $data, $orderType, true);
    }

    /**
     * What the refund payload says about the refund, for writing it on the
     * transaction: its id, the money in the order's currency, and each
     * refunded item with its quantity and money.
     *
     * A refund in a currency that could not be put in the order's has no
     * amount. Its items still say what came back, and their money is read in
     * the order's currency.
     *
     * @param array<string, mixed> $data The payload root.
     */
    protected function refundDetails(RefundCoverage $coverage, array $data, RefundAssessment $assessment): RefundDetails
    {
        $idPath = $coverage->getRefundIdPath();
        $reference = $idPath === null ? null : $this->reader->get($data, $idPath);
        $lines = [];
        $itemsPath = $coverage->getRefundedItemsPath();
        $items = $itemsPath === null ? null : $this->reader->get($data, $itemsPath);
        $currencyPath = $coverage->getCurrencyPath();
        $currency = $currencyPath === null ? '' : (string) $this->reader->get($data, $currencyPath, '');

        foreach (is_array($items) ? $items : [] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $lineId = $this->reader->get($item, (string) $coverage->getRefundedLineIdPath());
            $quantity = $this->reader->get($item, (string) $coverage->getRefundedQuantityPath());
            $amountPath = $coverage->getRefundedLineAmountPath();
            $amount = $amountPath === null ? null : $this->amounts->read(
                $item,
                PayloadAmount::at($amountPath),
                $coverage->getAmountFormat(),
                $currency,
                $coverage->getZeroDecimalCurrencies()
            );

            if (!is_string($lineId) && !is_int($lineId)) {
                continue;
            }

            $lines[] = new RefundedLine((string) $lineId, is_numeric($quantity) ? (int) $quantity : 0, $amount);
        }

        return new RefundDetails(
            is_string($reference) || is_int($reference) ? (string) $reference : null,
            $assessment->getAmountInOrderCurrency(),
            $lines,
            $coverage->isCumulative(),
            $this->definition->getSlug(),
            RefundDetails::KIND_REFUND
        );
    }

    /**
     * Remembers an already-recorded order under one more external id.
     *
     * Some platforms name an order under a different id at different points
     * in its life — Stripe's invoice id on `invoice.paid`, its payment intent
     * id on `charge.refunded` — and on newer API versions the two payloads
     * share no id at all. A mapping that declares an alias id path lets a
     * later, differently-shaped event close that gap without a platform API
     * call: find the order already on record, then remember it under the new
     * id too, so {@see self::mapRefund()} still finds it.
     *
     * The alias can arrive before the event that records the order, since
     * platforms do not send events in order. It is then kept, and applied
     * when the order is recorded ({@see PendingOrderAliasService}). The
     * delivery is still answered with 200, because most aliases name an
     * order Siren never records, such as an invoice nobody referred.
     *
     * @param OutcomeMapping $mapping The alias mapping.
     * @param array<string, mixed> $data The payload root.
     * @return InboundWebhookResult
     */
    protected function mapAlias(OutcomeMapping $mapping, array $data): InboundWebhookResult
    {
        $transaction = null;

        foreach ($mapping->getExternalIdPaths() as $path) {
            $candidate = $this->commerce->firstStringValue($data, [$path]);

            if ($candidate === null) {
                continue;
            }

            $transaction = $this->commerce->findTransactionByExternalId($candidate, $this->orderExternalType());

            if ($transaction !== null) {
                break;
            }
        }

        $aliasPath = $mapping->getAliasIdPath();
        $aliasId = $aliasPath === null ? null : $this->commerce->firstStringValue($data, [$aliasPath]);

        if ($aliasId === null) {
            return InboundWebhookResult::ignored('Payload carries no alias id.');
        }

        if ($transaction === null) {
            // The platform may send the alias before the event that records
            // the order. It is kept, and applied when the order is recorded.
            $orderId = $this->commerce->firstStringValue($data, $mapping->getExternalIdPaths());

            if ($orderId === null || $this->pendingAliases === null) {
                return InboundWebhookResult::ignored('No Siren transaction found to alias.');
            }

            $this->pendingAliases->hold($this->definition->getSlug(), $this->orderExternalType(), $orderId, $aliasId);

            return InboundWebhookResult::ignored('No Siren transaction found yet. The alias ' . $aliasId . ' is kept until order ' . $orderId . ' is recorded.');
        }

        $this->commerce->rememberTransactionAs($transaction->getId(), $aliasId, $this->orderExternalType());

        return InboundWebhookResult::ignored('Order aliased under ' . $aliasId . '.');
    }

    /**
     * Assesses a refund against an order still held for a checkout claim.
     *
     * @param OutcomeMapping $mapping The refund mapping.
     * @param array<string, mixed> $data The payload root.
     * @return RefundAssessment|null The assessment, or null when no order is held or the mapping declares no coverage.
     */
    protected function assessHeldOrder(OutcomeMapping $mapping, array $data): ?RefundAssessment
    {
        $coverage = $mapping->getRefundCoverage();

        if ($coverage === null || $this->storefront === null || $this->definition->getStorefront() === null) {
            return null;
        }

        foreach ($mapping->getExternalIdPaths() as $path) {
            $candidate = $this->commerce->firstStringValue($data, [$path]);
            $held = $candidate === null ? null : $this->storefront->findHeldOrder($this->definition->getSlug(), $candidate);

            if ($held === null) {
                continue;
            }

            $lines = $held->getOrderLines() ?? $this->commerce->buildOrderDetails($held->getAmount(), (string) $held->getCurrency());

            return $this->refunds->assess($coverage, $data, fn(): RecordedOrder => RecordedOrder::fromLines($lines));
        }

        return null;
    }

    /**
     * Describes how a live refund like this test one would be treated, when the payload alone can say.
     *
     * @param OutcomeMapping $mapping The refund mapping.
     * @param array<string, mixed> $data The payload root.
     * @return string|null
     */
    protected function previewRefundNote(OutcomeMapping $mapping, array $data): ?string
    {
        $coverage = $mapping->getRefundCoverage();

        if ($coverage === null || $coverage->getOrderAmount() === []) {
            return null;
        }

        // The order amount is on the payload, so no recorded order is read.
        $assessment = $this->refunds->assess($coverage, $data, fn(): ?RecordedOrder => null);

        return $assessment->isWhole() || $assessment->getRefundedAmount() === null
            ? null
            : 'Partial refund. A live refund like this is recorded on the transaction, and the rewards that were not paid out are recalculated.';
    }

    /**
     * Drops a held order that is refunded before a claim credits it, so a late claim can never credit a refunded order.
     *
     * @param OutcomeMapping $mapping The refund mapping.
     * @param array<string, mixed> $data The payload root.
     * @return bool Whether a held order was dropped.
     */
    protected function forgetHeldOrder(OutcomeMapping $mapping, array $data): bool
    {
        $storefront = $this->definition->getStorefront();

        // Only a source that takes checkout claims ever holds an order.
        if ($this->storefront === null || $storefront === null || !$storefront->takesClaims()) {
            return false;
        }

        foreach ($mapping->getExternalIdPaths() as $path) {
            $candidate = $this->commerce->firstStringValue($data, [$path]);

            if ($candidate !== null && $this->storefront->forgetHeld($this->definition->getSlug(), $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Builds the SaleTriggered event for a sale or renewal.
     *
     * @param OutcomeMapping $mapping The mapping.
     * @param array<string, mixed> $data The payload root.
     * @param int $opportunityId The attributed opportunity.
     * @param string $externalId The order external id.
     * @return SaleTriggered
     */
    protected function buildSale(OutcomeMapping $mapping, array $data, ?int $opportunityId, string $externalId): SaleTriggered
    {
        return $this->saleOf($opportunityId, $this->ownedLines($mapping, $data), $externalId);
    }

    /**
     * The sale event for an order's lines.
     *
     * @param int $opportunityId The attributed opportunity.
     * @param array<int, array<string, mixed>> $lines The order's lines.
     * @param string $externalId The order external id.
     * @return SaleTriggered
     */
    protected function saleOf(?int $opportunityId, array $lines, string $externalId): SaleTriggered
    {
        return new SaleTriggered(
            $opportunityId,
            $lines,
            $this->types->integration($this->definition->getSlug()),
            $externalId,
            $this->orderExternalType()
        );
    }

    /**
     * The order's lines, each product line stamped with its owners.
     *
     * @param OutcomeMapping $mapping The mapping.
     * @param array<string, mixed> $data The payload root.
     * @return array<int, array<string, mixed>>
     */
    protected function ownedLines(OutcomeMapping $mapping, array $data): array
    {
        $lines = $this->orderLines($mapping, $data);

        return $this->owners === null ? $lines : $this->owners->withOwners($this->types->source($this->definition->getSlug()), $lines);
    }

    /**
     * The sale for an order nothing credits: no tracking id, no coupon anyone
     * active holds, and no product an owner would be paid on.
     *
     * A store's sales are Siren data, whether or not anyone earns on them. Some
     * distributions pay on a store's total sales, and a merchant can credit a
     * sale by hand later. So it is recorded with no opportunity, opens none, and
     * earns nothing. Lines a sale could not be recorded with stay ignored.
     *
     * It decides nothing about any other sale. This runs only after everything
     * that could credit the order has said no, and it leaves no customer or
     * subscription mapping behind for a later order to find.
     *
     * @param OutcomeMapping $mapping The sale mapping.
     * @param array<string, mixed> $data The payload root.
     * @param string $externalId The order external id.
     * @return InboundWebhookResult|null The sale, or null when its lines can't be recorded.
     */
    protected function unreferredSale(OutcomeMapping $mapping, array $data, string $externalId): ?InboundWebhookResult
    {
        $lines = $this->ownedLines($mapping, $data);

        return SaleLineLimits::problemWith($lines) !== null
            ? null
            : InboundWebhookResult::withEvents($this->saleOf(null, $lines, $externalId));
    }

    /**
     * The sale for an order nobody referred, when it sells a product whose
     * owner a program would pay.
     *
     * The order is recorded on a fresh opportunity. Only the "Collaborator
     * Product Sold" trigger engages anyone on it, so the owners are paid and
     * no referral program is. Lines a sale could not be recorded with are
     * left to be ignored as before, so no opportunity is opened for them.
     *
     * @param OutcomeMapping $mapping The sale or renewal mapping.
     * @param array<string, mixed> $data The payload root.
     * @param string $externalId The order external id.
     * @return InboundWebhookResult|null The sale, or null when no owner would be paid.
     */
    protected function ownedProductSale(OutcomeMapping $mapping, array $data, string $externalId): ?InboundWebhookResult
    {
        if ($this->owners === null) {
            return null;
        }

        $lines = $this->ownedLines($mapping, $data);

        if (SaleLineLimits::problemWith($lines) !== null || !$this->owners->paysAnOwner($lines)) {
            return null;
        }

        return InboundWebhookResult::withEvents($this->saleOf($this->owners->openOpportunity(), $lines, $externalId))
            ->openedForProductOwner();
    }

    /**
     * Builds the transaction lines for a sale or renewal.
     *
     * Typed lines when the mapping declares a breakdown the payload can fill,
     * otherwise one product line for the order total.
     *
     * @param OutcomeMapping $mapping The mapping.
     * @param array<string, mixed> $data The payload root.
     * @return array<int, array<string, mixed>>
     */
    protected function orderLines(OutcomeMapping $mapping, array $data): array
    {
        $value = $this->resolveValue($mapping, $data);
        $breakdown = $mapping->getBreakdown();
        $currency = $this->orderCurrency($mapping, $data);

        if ($breakdown === null) {
            return $this->commerce->buildOrderDetails($value, $currency);
        }

        $lines = $this->lines->build(
            $breakdown,
            $data,
            $value,
            $mapping->getAmountFormat(),
            $currency,
            $mapping->getZeroDecimalCurrencies()
        );

        if ($lines === null) {
            return $this->commerce->buildOrderDetails($value, $currency);
        }

        if ($currency === '') {
            return $lines;
        }

        // Every line is in the order's currency, as every WooCommerce line
        // carries the store currency.
        return array_map(fn(array $line): array => ['units' => strtoupper($currency)] + $line, $lines);
    }

    /**
     * The order's currency code as the payload spells it, or empty when the mapping reads none.
     *
     * @param OutcomeMapping $mapping The mapping.
     * @param array<string, mixed> $data The payload root.
     * @return string
     */
    protected function orderCurrency(OutcomeMapping $mapping, array $data): string
    {
        $currencyPath = $mapping->getCurrencyPath();
        $currency = $currencyPath === null ? '' : $this->reader->get($data, $currencyPath, '');

        // Only a three-letter code is a currency. Anything else is left off,
        // so the line reads as the org's currency, as it always did.
        return is_string($currency) && preg_match('/^[A-Za-z]{3}$/', $currency) === 1 ? $currency : '';
    }

    /**
     * Persists the customer → opportunity mapping when the mapping declares one.
     *
     * @param OutcomeMapping $mapping The sale mapping.
     * @param array<string, mixed> $data The payload root.
     * @param int $opportunityId The opportunity that produced this customer.
     * @return void
     */
    protected function rememberCustomer(OutcomeMapping $mapping, array $data, int $opportunityId): void
    {
        $customerPath = $mapping->getCustomerIdPath();

        if ($customerPath === null) {
            return;
        }

        $customerId = $this->commerce->firstStringValue($data, [$customerPath]);

        if ($customerId === null) {
            return;
        }

        $this->commerce->rememberCustomerOpportunity($customerId, $opportunityId, $this->customerExternalType());
    }

    /**
     * Resolves the tracking (opportunity) id from the mapping's attribution paths.
     *
     * Each path is tried in order. On a source with a storefront, a visit
     * token this org signed is read first. A bare opportunity id counts only
     * when the source has no storefront, or its storefront says the paths
     * took bare ids before it existed ({@see StorefrontAttribution::trustsServerIds()}).
     *
     * @param OutcomeMapping $mapping The sale mapping.
     * @param array<string, mixed> $data The payload root.
     * @return int|null
     */
    protected function resolveAttribution(OutcomeMapping $mapping, array $data): ?int
    {
        $storefront = $this->definition->getStorefront();

        // A storefront's attribute is written by browser code, which anyone
        // can call. There, only a visit token this org signed names an
        // opportunity, unless the source already took bare ids from its
        // merchants' servers before it had a storefront.
        $bareIdsTrusted = $storefront === null || $storefront->trustsServerIds();

        foreach ($mapping->getAttributionPaths() as $path) {
            $candidate = $this->reader->get($data, $path);

            if ($storefront !== null && $this->storefront !== null) {
                $verified = $this->storefront->verifyVisitToken($this->definition->getSlug(), $candidate);

                if ($verified !== null) {
                    return $verified;
                }
            }

            if (!$bareIdsTrusted) {
                continue;
            }

            if (is_int($candidate) && $candidate > 0) {
                return $candidate;
            }

            if (is_string($candidate) && ctype_digit($candidate) && (int) $candidate > 0) {
                return (int) $candidate;
            }
        }

        return null;
    }

    /**
     * Adds the shopper behind a recorded sale, so Siren keeps a customer for
     * a referred shopper: the platform's customer id, the keyed hash of
     * their email and the name they gave. The email is hashed here and
     * dropped. A sale with no opportunity, or a payload that names no
     * customer, adds nothing.
     *
     * @param array<string, mixed> $data The payload root.
     */
    protected function identifyCustomer(InboundWebhookResult $result, OutcomeMapping $mapping, array $data): InboundWebhookResult
    {
        // A test-mode purchase is the merchant trying their own checkout. It
        // keeps no customer, so no test shopper is ever merged into a real
        // one or linked to a real customer's later orders.
        if ($this->customerEmails === null || $this->types->isTest()) {
            return $result;
        }

        $opportunityId = null;

        foreach ($result->getEvents() as $event) {
            if ($event instanceof SaleTriggered) {
                $opportunityId = $event->getOpportunityId();
            }
        }

        if ($opportunityId === null) {
            return $result;
        }

        $details = $mapping->getCustomer();
        $email = $details === null ? null : $this->commerce->firstStringValue($data, $details->getEmailPaths());
        $name = $details === null ? null : $this->commerce->firstStringValue($data, $details->getNamePaths());

        if ($details !== null && $name === null) {
            $name = trim(
                (string) $this->commerce->firstStringValue($data, $details->getFirstNamePaths()) . ' '
                . (string) $this->commerce->firstStringValue($data, $details->getLastNamePaths())
            );
        }

        try {
            $hash = $email === null ? null : $this->customerEmails->hash($email);
        } catch (DatastoreErrorException $e) {
            $hash = null;
        }

        try {
            $fact = new CustomerFact(
                $this->definition->getSlug(),
                $this->customerId($mapping, $data),
                $hash?->getHash(),
                $hash?->getKeyId(),
                $name,
                $opportunityId,
                $this->types->propertyId()
            );
        } catch (\InvalidArgumentException $e) {
            return $result;
        }

        return $fact->namesSomeone() ? $result->addEvent(new CustomerIdentified($fact, true)) : $result;
    }

    /**
     * The opportunity, unless it no longer exists or was retired because its
     * shopper's data was erased. A browser or order that still carries such an
     * opportunity's token is treated as carrying none.
     */
    protected function unlessErased(?int $opportunityId): ?int
    {
        if ($opportunityId === null || $this->opportunities === null) {
            return $opportunityId;
        }

        try {
            $opportunity = $this->opportunities->find($opportunityId);
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            return $opportunityId;
        }

        return $opportunity instanceof Opportunity && $opportunity->isErased() ? null : $opportunityId;
    }

    /**
     * Resolves the opportunity from the storefront's later carriers.
     *
     * Tried only when the order carries no tracking id of its own: first a
     * checkout claim whose total matches this order's, then the referral
     * parameter on the page the shopper first landed on.
     *
     * @param string $externalId The order id.
     * @param array<string, mixed> $data The payload root.
     * @return int|null
     */
    protected function resolveStorefrontAttribution(string $externalId, array $data): ?int
    {
        $storefront = $this->definition->getStorefront();

        if ($storefront === null || $this->storefront === null) {
            return null;
        }

        [$total, $currency] = $this->claimTotal($data);

        if ($total !== null && $currency !== null) {
            $claimed = $this->storefront->findClaim($this->definition->getSlug(), $externalId, $total, $currency);

            if ($claimed !== null) {
                return $claimed;
            }
        }

        $landingPath = $storefront->getLandingUrlPath();

        if ($landingPath === null) {
            return null;
        }

        $landingUrl = $this->reader->get($data, $landingPath);

        return $this->storefront->opportunityFromLanding(is_string($landingUrl) ? $landingUrl : null);
    }

    /**
     * Holds an order with no carrier, so a checkout claim that arrives later can still credit it.
     *
     * @param OutcomeMapping $mapping The sale mapping.
     * @param array<string, mixed> $data The payload root.
     * @param string $externalId The order id.
     * @param string[] $codes The coupon codes the order used, kept so the claim or the expiry sweep raises them.
     * @return bool Whether the order was held.
     */
    protected function holdForClaim(OutcomeMapping $mapping, array $data, string $externalId, array $codes = []): bool
    {
        $storefront = $this->definition->getStorefront();

        // A test-mode order is never held. The sweep that settles held orders
        // runs later, outside the test delivery, and would record it as live.
        if ($storefront === null || $this->storefront === null || !$storefront->takesClaims() || $this->types->isTest()) {
            return false;
        }

        [$total, $currency] = $this->claimTotal($data);

        if ($total === null || $currency === null) {
            return false;
        }

        $currencyPath = $mapping->getCurrencyPath();
        $saleCurrency = $currencyPath === null ? '' : strtolower((string) $this->reader->get($data, $currencyPath, ''));
        $customerPath = $mapping->getCustomerIdPath();

        $this->storefront->hold(new InboundHeldOrder(
            0,
            $this->definition->getSlug(),
            $externalId,
            $this->resolveValue($mapping, $data),
            $saleCurrency === '' ? null : $saleCurrency,
            $total,
            $currency,
            $customerPath === null ? null : $this->commerce->firstStringValue($data, [$customerPath]),
            null,
            $mapping->getBreakdown() === null ? null : $this->orderLines($mapping, $data),
            $codes
        ));

        return true;
    }

    /**
     * Reads the order total a checkout claim must match.
     *
     * @param array<string, mixed> $data The payload root.
     * @return array{0: int|null, 1: string|null} The total in minor units and its lower-case currency.
     */
    protected function claimTotal(array $data): array
    {
        $storefront = $this->definition->getStorefront();

        if ($storefront === null || !$storefront->takesClaims()) {
            return [null, null];
        }

        $total = StorefrontAttributionService::minorUnits($this->reader->get($data, (string) $storefront->getClaimAmountPath()));
        $currency = $this->reader->get($data, (string) $storefront->getClaimCurrencyPath());
        $currency = is_string($currency) && preg_match('/^[A-Za-z]{3}$/', $currency) === 1 ? strtolower($currency) : null;

        return [$total, $currency];
    }

    /**
     * Normalizes the mapping's amount field into Siren minor units.
     *
     * @param OutcomeMapping $mapping The mapping.
     * @param array<string, mixed> $data The payload root.
     * @return int
     */
    protected function resolveValue(OutcomeMapping $mapping, array $data): int
    {
        $amountPath = $mapping->getAmountPath();
        $rawAmount = $amountPath === null ? 0 : $this->reader->get($data, $amountPath);

        $currencyPath = $mapping->getCurrencyPath();
        $currency = $currencyPath === null ? '' : (string) $this->reader->get($data, $currencyPath, '');

        return $this->commerce->normalizeToCents(
            $rawAmount,
            $mapping->getAmountFormat(),
            $currency,
            $mapping->getZeroDecimalCurrencies()
        );
    }

    /**
     * Checks that every guard on the mapping is satisfied by the payload.
     *
     * @param OutcomeMapping $mapping The mapping.
     * @param array<string, mixed> $data The payload root.
     * @return bool
     */
    protected function guardsPass(OutcomeMapping $mapping, array $data): bool
    {
        foreach ($mapping->getGuards() as $guard) {
            if ($this->reader->get($data, $guard['path']) !== $guard['equals']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolves the event type from the definition's header or body path.
     *
     * @param Request $request The request.
     * @param array<string, mixed> $body The decoded body.
     * @return string|null
     */
    protected function resolveEventType(Request $request, array $body): ?string
    {
        $header = $this->definition->getEventTypeHeader();

        if ($header !== null) {
            $value = $request->getHeader($header);

            return is_string($value) && $value !== '' ? $value : null;
        }

        $path = $this->definition->getEventTypePath();

        if ($path !== null) {
            $value = $this->reader->get($body, $path);

            return is_string($value) && $value !== '' ? $value : null;
        }

        return null;
    }

    /**
     * Reads the platform's event id from the definition's event-id path.
     *
     * @param array<string, mixed> $body The decoded body.
     * @return string|null
     */
    protected function resolveEventId(array $body): ?string
    {
        $path = $this->definition->getEventIdPath();

        if ($path === null) {
            return null;
        }

        $value = $this->reader->get($body, $path);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Resolves the payload root: the whole body, or the definition's data path.
     *
     * @param array<string, mixed> $body The decoded body.
     * @return mixed The payload root (expected to be an array).
     */
    protected function resolveDataRoot(array $body)
    {
        $root = $this->definition->getDataRootPath();

        if ($root === null) {
            return $body;
        }

        return $this->reader->get($body, $root);
    }

    /**
     * @return string The order mapping external type (e.g. 'stripe_order@property:7').
     */
    protected function orderExternalType(): string
    {
        return $this->types->order($this->definition->getSlug());
    }

    /**
     * @return string The customer mapping external type (e.g. 'stripe_customer@property:7').
     */
    protected function customerExternalType(): string
    {
        return $this->types->customer($this->definition->getSlug());
    }

    /**
     * @return string The external type a subscription's first sale is remembered under (e.g. 'stripe_subscription@property:7').
     */
    protected function subscriptionExternalType(): string
    {
        return $this->types->subscription($this->definition->getSlug());
    }

    /**
     * What the definition reads: coupons when any of its mappings reads an
     * order's coupon codes, and customers when any names the order's
     * customer, as Shopify's and Stripe's sales do, and products when it maps
     * the store's product events.
     *
     * @return list<string>
     */
    public function getSupportedFeatures(): array
    {
        $features = [];

        foreach ($this->definition->getMappings() as $mapping) {
            if ($mapping->getCouponCodes() !== null) {
                $features[Features::Coupons] = true;
            }

            if ($mapping->getCustomer() !== null || $mapping->getCustomerIdPath() !== null) {
                $features[Features::Customers] = true;
            }
        }

        if ($this->definition->getProductMappings() !== []) {
            $features[Features::Products] = true;
        }

        return array_keys($features);
    }

    /** @inheritDoc */
    public function deliveryTopic(Request $request): ?string
    {
        $type = $this->resolveEventType($request, $request->getParams());

        if ($type === null) {
            return null;
        }

        foreach ($this->definition->getDeliveryTopics() as $topic) {
            if ($topic['topic'] === $type) {
                return $type;
            }
        }

        return null;
    }

    /**
     * @inheritDoc
     *
     * Kept to a host name's characters and length, since a refused
     * delivery's header has not been verified.
     */
    public function deliverySender(Request $request): ?string
    {
        $header = $this->definition->getStoreIdentity()?->senderHeader;

        if ($header === null) {
            return null;
        }

        $value = $request->getHeader($header);

        if (!is_string($value)) {
            return null;
        }

        $value = strtolower(trim($value));

        return preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/', $value) === 1 ? $value : null;
    }

    /** @inheritDoc */
    public function deliveryTopics(): array
    {
        return $this->definition->getDeliveryTopics();
    }

    /** @inheritDoc */
    public function acknowledgesRefusedDeliveries(): bool
    {
        return $this->definition->acknowledgesRefusedDeliveries();
    }

    /** @inheritDoc */
    public function storeIdentity(): ?StoreIdentity
    {
        return $this->definition->getStoreIdentity();
    }
}

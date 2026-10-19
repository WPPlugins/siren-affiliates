<?php

namespace Siren\Inbound\Service\Sources;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Commerce\Events\PartialRefundReceived;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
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
use Siren\Inbound\Core\Models\StorefrontAttribution;
use Siren\Inbound\Core\Support\JsonPathReader;
use Siren\Inbound\Service\Services\OrderLinesBuilder;
use Siren\Inbound\Service\Services\PayloadAmountReader;
use Siren\Inbound\Service\Services\ProductOwnershipService;
use Siren\Inbound\Service\Services\RefundCoverageResolver;
use Siren\Inbound\Service\Services\StorefrontAttributionService;
use Siren\Inbound\Service\Signature\SignatureVerifierFactory;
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
 * {@see PartialRefundReceived}, which records a note and leaves the
 * commission in place.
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
 * @see \Siren\Inbound\Service\Services\ProductOwnershipService
 * @see \Siren\Inbound\Service\Services\HeldOrderExpiryService
 *
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSourceFactory
 * @see \Siren\Inbound\Service\Definitions\StripeSourceDefinition
 * @see \Siren\Inbound\Service\Definitions\ShopifySourceDefinition
 */
class GenericCommerceSource implements InboundSourceStrategy, SupportsTestMode, SupportsStorefrontVisits
{
    protected SourceDefinition $definition;
    protected CommerceMappingService $commerce;
    protected SignatureVerifierFactory $verifiers;
    protected JsonPathReader $reader;
    protected ?StorefrontAttributionService $storefront;
    protected OrderLinesBuilder $lines;
    protected RefundCoverageResolver $refunds;
    protected ?ProductOwnershipService $owners;

    /**
     * @param SourceDefinition $definition The integration recipe.
     * @param CommerceMappingService $commerce The shared commerce engine.
     * @param SignatureVerifierFactory $verifiers Signature verifiers by scheme.
     * @param JsonPathReader $reader The payload path reader.
     * @param StorefrontAttributionService|null $storefront The order-claim and landing-page carriers, for definitions with a storefront. Without it only the cart attribute attributes a sale.
     * @param OrderLinesBuilder|null $lines Splits an order into typed lines. Built from the reader and engine when not given.
     * @param RefundCoverageResolver|null $refunds Tells a whole refund from a partial one. Built from the reader and engine when not given.
     * @param ProductOwnershipService|null $owners Who owns the products an order sold. Without it no line carries owners and an unreferred order is never recorded.
     */
    public function __construct(
        SourceDefinition                $definition,
        CommerceMappingService          $commerce,
        SignatureVerifierFactory        $verifiers,
        JsonPathReader                  $reader,
        ?StorefrontAttributionService   $storefront = null,
        ?OrderLinesBuilder              $lines = null,
        ?RefundCoverageResolver         $refunds = null,
        ?ProductOwnershipService        $owners = null
    ) {
        $this->owners = $owners;
        $amounts = new PayloadAmountReader($reader, $commerce);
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
                return $this->mapSale($mapping, $data);
            case OutcomeMapping::OUTCOME_RENEWAL:
                return $this->mapRenewal($mapping, $data);
            case OutcomeMapping::OUTCOME_REFUND:
                return $this->mapRefund($mapping, $data);
            default:
                return InboundWebhookResult::ignored('Unsupported outcome: ' . $mapping->getOutcome() . '.');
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
     * check and the renewal's customer lookup read live mappings, which never
     * hold test orders or test customers, so they are left to the caller,
     * which keeps its own record of earlier test events.
     */
    public function previewTestEvent(Request $request): InboundTestPreview
    {
        $body = $request->getParams();
        $eventId = $this->resolveEventId($body);
        $type = $this->resolveEventType($request, $body);

        if ($type === null) {
            return InboundTestPreview::ignored('No event type on inbound payload.', $eventId);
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

        $opportunityId = $this->resolveAttribution($mapping, $data)
            ?? $this->resolveStorefrontAttribution($externalId, $data);

        if ($opportunityId === null) {
            if ($this->holdForClaim($mapping, $data, $externalId)) {
                return InboundWebhookResult::ignored('No Siren tracking id on payload. Held for a checkout claim.');
            }

            $opportunityId = $this->returningCustomer($mapping, $data);
        }

        if ($opportunityId === null) {
            $owned = $this->ownedProductSale($mapping, $data, $externalId);

            return $owned === null
                ? InboundWebhookResult::ignored('No Siren tracking id on payload.')
                : $this->rememberSubscription($owned, $mapping, $data);
        }

        $this->rememberCustomer($mapping, $data, $opportunityId);

        return $this->rememberSubscription(
            InboundWebhookResult::withEvents($this->buildSale($mapping, $data, $opportunityId, $externalId)),
            $mapping,
            $data
        );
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
                ?? InboundWebhookResult::ignored('No opportunity mapping for customer on renewal.');
        }

        return InboundWebhookResult::withEvents($this->buildSale($mapping, $data, $opportunityId, $externalId));
    }

    /**
     * Maps a refund: resolves the original transaction by external-id candidate.
     *
     * @param OutcomeMapping $mapping The refund mapping.
     * @param array<string, mixed> $data The payload root.
     * @return InboundWebhookResult
     */
    protected function mapRefund(OutcomeMapping $mapping, array $data): InboundWebhookResult
    {
        foreach ($mapping->getExternalIdPaths() as $path) {
            $candidate = $this->commerce->firstStringValue($data, [$path]);

            if ($candidate === null) {
                continue;
            }

            $transaction = $this->commerce->findTransactionByExternalId($candidate, $this->orderExternalType());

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

            if ($assessment->isWhole()) {
                return InboundWebhookResult::withEvents(new RefundTriggered($transaction));
            }

            return InboundWebhookResult::withEvents(new PartialRefundReceived(
                $transaction,
                $this->definition->getSlug(),
                $assessment->getRefundedAmount(),
                $assessment->getOrderAmount(),
                $assessment->getReason()
            ));
        }

        $held = $this->assessHeldOrder($mapping, $data);

        if ($held !== null && !$held->isWhole()) {
            return InboundWebhookResult::ignored('Partial refund of an order still waiting for its checkout claim. The order stays held, so a claim can still credit it.');
        }

        if ($this->forgetHeldOrder($mapping, $data)) {
            return InboundWebhookResult::ignored('Refunded before any claim credited it. The held order was dropped.');
        }

        return InboundWebhookResult::ignored('No Siren transaction found for refunded order.');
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
            : 'Partial refund. A live refund like this leaves the commission in place and adds a note to the transaction.';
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
    protected function buildSale(OutcomeMapping $mapping, array $data, int $opportunityId, string $externalId): SaleTriggered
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
    protected function saleOf(int $opportunityId, array $lines, string $externalId): SaleTriggered
    {
        return new SaleTriggered(
            $opportunityId,
            $lines,
            $this->definition->getSlug(),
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

        return $this->owners === null ? $lines : $this->owners->withOwners($this->definition->getSlug(), $lines);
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

        return InboundWebhookResult::withEvents($this->saleOf($this->owners->openOpportunity(), $lines, $externalId));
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
     * @return bool Whether the order was held.
     */
    protected function holdForClaim(OutcomeMapping $mapping, array $data, string $externalId): bool
    {
        $storefront = $this->definition->getStorefront();

        if ($storefront === null || $this->storefront === null || !$storefront->takesClaims()) {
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
            $mapping->getBreakdown() === null ? null : $this->orderLines($mapping, $data)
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
     * @return string The order mapping external type (e.g. 'stripe_order').
     */
    protected function orderExternalType(): string
    {
        return $this->definition->getSlug() . '_order';
    }

    /**
     * @return string The customer mapping external type (e.g. 'stripe_customer').
     */
    protected function customerExternalType(): string
    {
        return $this->definition->getSlug() . '_customer';
    }

    /**
     * @return string The external type a subscription's first sale is remembered under (e.g. 'stripe_subscription').
     */
    protected function subscriptionExternalType(): string
    {
        return $this->definition->getSlug() . '_subscription';
    }
}

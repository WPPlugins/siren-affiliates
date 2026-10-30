<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\EngineActivity\Core\Exceptions\PausedIngestRefusedException;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\EngineActivity\Core\Interfaces\ReplaysPausedIngests;
use Siren\EngineActivity\Core\Models\PausedIngest;
use Siren\EngineActivity\Core\Support\ReplayedRequest;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Interfaces\StorefrontVisitGuard;
use Siren\Inbound\Core\Interfaces\SupportsStorefrontVisits;
use Siren\Inbound\Core\Models\InboundHeldOrder;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Services\InboundBindingTypes;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Inbound\Service\Services\OrderCouponService;
use Siren\Inbound\Service\Services\ProductOwnershipService;
use Siren\Inbound\Service\Services\StorefrontAttributionService;
use Siren\Inbound\Service\Services\StorefrontVisitTokenService;
use Siren\Validations\Core\SaleLineLimits;

/**
 * POST /storefront/{sourceSlug}/{storefrontKey}/orders records which opportunity a paid order belongs to.
 *
 * The second carrier. Express checkout buttons (Buy it now, Shop Pay, Apple
 * Pay, and the other accelerated checkouts) skip the cart, and Shopify says
 * they do not support cart attributes, so the cart attribute never reaches
 * those orders. The checkout pixel the merchant adds under Settings, Customer
 * events, reads the visit token from the storefront's first-party storage
 * when the Thank you page loads, and sends it here with the order.
 *
 * Body: { visitToken, orderId, total, currency }
 *
 * - `visitToken` must be one this org signed. A bare opportunity id is
 *   never accepted, so a caller can only claim for an opportunity a visit
 *   gave them.
 * - `total` and `currency` are the order total the checkout reported. The
 *   claim only counts for an order whose own total matches, so a caller who
 *   does not know an order's exact total cannot take it.
 *
 * If the paid-order webhook already arrived and was held for want of a
 * carrier, a matching claim turns it into the sale now, through the same
 * sale ingestion the webhook uses. Otherwise the claim waits for the
 * webhook, which looks it up. When the two run at the same moment and miss
 * each other, the pixel's retry, or the next claim from any shopper, settles
 * the order ({@see StorefrontAttributionService::reconcile()}). An order
 * whose sale is already recorded is never re-attributed.
 *
 * A held order's coupon codes are raised on the claimed opportunity just
 * before its sale, as the webhook raises them for an order it records
 * straight away ({@see OrderCouponService}).
 *
 * Response: { claimed, credited }. Nothing else, and never a reason.
 *
 * While the org's engine is paused, a claim with a valid token is queued
 * and answered with 202 and `{ claimed: false, credited: false, queued: true }`.
 * `claimed` is false so the pixel stops asking. The claim is settled when it
 * replays, after any webhook for the same order that arrived before it.
 *
 * @see \Siren\Inbound\Service\Services\StorefrontAttributionService
 * @see \Siren\Inbound\Core\Interfaces\StorefrontVisitGuard
 */
class RecordStorefrontOrderClaim implements Controller, HasMiddleware, RunsInUnitOfWork, ReplaysPausedIngests
{
    protected Response $response;
    protected StorefrontVisitGuard $guard;
    protected InboundSourceProviderService $sources;
    protected StorefrontVisitTokenService $tokens;
    protected StorefrontAttributionService $storefront;
    protected CommerceMappingService $commerce;
    protected SaleIngestion $sales;
    protected EngineGate $engineGate;
    protected PausedIngestQueue $pausedEvents;
    protected ?ProductOwnershipService $owners;
    protected ?OrderCouponService $coupons;
    protected InboundBindingTypes $types;

    /**
     * @param ProductOwnershipService|null $owners Stamps product lines with their owners. The container always supplies it.
     * @param OrderCouponService|null $coupons Raises a held order's coupon codes with its sale. The container always supplies it.
     * @param InboundBindingTypes|null $types Keeps the order's records under the Property's types. The container always supplies it.
     */
    public function __construct(
        Response                     $response,
        StorefrontVisitGuard         $guard,
        InboundSourceProviderService $sources,
        StorefrontVisitTokenService  $tokens,
        StorefrontAttributionService $storefront,
        CommerceMappingService       $commerce,
        SaleIngestion         $sales,
        EngineGate                   $engineGate,
        PausedIngestQueue            $pausedEvents,
        ?ProductOwnershipService     $owners = null,
        ?OrderCouponService          $coupons = null,
        ?InboundBindingTypes         $types = null
    ) {
        // Without the shared types, records are kept under the plain type, as before Properties.
        $this->types = $types ?? new InboundBindingTypes(new InboundPropertyContext());
        $this->coupons = $coupons;
        $this->pausedEvents = $pausedEvents;
        $this->owners = $owners;
        $this->response = $response;
        $this->guard = $guard;
        $this->sources = $sources;
        $this->tokens = $tokens;
        $this->storefront = $storefront;
        $this->commerce = $commerce;
        $this->sales = $sales;
        $this->engineGate = $engineGate;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [$this->guard];
    }

    /**
     * Records the claim, and credits a held order it matches.
     *
     * @param Request $request The HTTP request.
     * @return Response
     * @throws DatastoreErrorException When the claim could not be saved.
     */
    public function getResponse(Request $request): Response
    {
        $slug = (string) $request->getParam('sourceSlug');
        if (!$this->takesClaims($slug)) {
            return $this->response->setError('Not found.', 404);
        }

        $claim = $this->readClaim($request);

        if ($claim === null) {
            return $this->response->setError('An order id, total, and currency are required.', 400);
        }

        [$orderId, $total, $currency] = $claim;
        $opportunityId = $this->tokens->verify($slug, $request->getParam('visitToken'));

        if ($opportunityId === null || $this->commerce->orderMappingExists($orderId, $this->types->order($slug))) {
            return $this->reply(false, false);
        }

        // Usage standing gates new engine work only. A paused org's claim is
        // queued, with the opportunity its token named. Only when the queue
        // cannot take it does the pixel get the 429.
        if ($this->pausedEvents->mustQueue()) {
            if ($this->pausedEvents->hasRoom() && $this->pausedEvents->queue(PausedIngest::KIND_STOREFRONT_CLAIM, $request, $opportunityId) !== null) {
                return $this->response->setJson([
                    'claimed' => false,
                    'credited' => false,
                    'queued' => true,
                ])->setStatus(202);
            }

            if (!$this->engineGate->isOpen()) {
                return $this->response->setError($this->engineGate->closedReason(), 429);
            }
        }

        [$claimed, $credited] = $this->settle($slug, $opportunityId, $orderId, $total, $currency);

        return $this->reply($claimed, $credited);
    }

    /**
     * Settles a claim that was queued while the engine was paused.
     *
     * The token was verified when the claim arrived, and the opportunity it
     * named was kept with the event.
     *
     * @inheritDoc
     */
    public function replayPausedIngest(PausedIngest $event): void
    {
        $request = ReplayedRequest::fromPausedEvent($event);
        $slug = (string) $request->getParam('sourceSlug');
        $claim = $this->readClaim($request);
        $opportunityId = $event->getOpportunityId();

        if (!$this->takesClaims($slug) || $claim === null || $opportunityId === null) {
            throw new PausedIngestRefusedException('The order claim can no longer be settled on this storefront.');
        }

        [$orderId, $total, $currency] = $claim;

        if ($this->commerce->orderMappingExists($orderId, $this->types->order($slug))) {
            return;
        }

        $this->settle($slug, $opportunityId, $orderId, $total, $currency);
    }

    /**
     * The order id, total in minor units, and lower-case currency a claim names.
     *
     * @param Request $request
     * @return array{0: string, 1: int, 2: string}|null Null when any of them is missing or malformed.
     */
    protected function readClaim(Request $request): ?array
    {
        $orderId = StorefrontAttributionService::orderId($request->getParam('orderId'));
        $total = StorefrontAttributionService::minorUnits($request->getParam('total'));
        $currency = $request->getParam('currency');

        if ($orderId === null || $total === null || !is_string($currency) || preg_match('/^[A-Za-z]{3}$/', $currency) !== 1) {
            return null;
        }

        return [$orderId, $total, strtolower($currency)];
    }

    /**
     * Records the claim and credits a held order it matches.
     *
     * @param string $slug The source slug.
     * @param int $opportunityId The opportunity the visit token named.
     * @param string $orderId The order id.
     * @param int $total The order total in minor units.
     * @param string $currency The lower-case currency.
     * @return array{0: bool, 1: bool} Whether the claim was recorded, and whether this order was credited.
     * @throws DatastoreErrorException When the claim could not be saved.
     */
    protected function settle(string $slug, int $opportunityId, string $orderId, int $total, string $currency): array
    {
        if (!$this->storefront->claim($slug, $opportunityId, $orderId, $total, $currency)) {
            return [false, false];
        }

        $held = $this->storefront->release($slug, $orderId, $total, $currency);
        $credited = $held !== null && $this->credit($slug, $opportunityId, $held);

        // Settle orders whose webhook and claim ran at the same moment and
        // missed each other, this one's included when the pixel retries.
        foreach ($this->storefront->reconcile($slug) as [$released, $claimedFor]) {
            $settled = $this->credit($slug, $claimedFor, $released);
            $credited = $credited || ($settled && $released->getExternalId() === $orderId);
        }

        return [true, $credited];
    }

    /**
     * Turns a held order into its sale.
     *
     * @param string $slug The source slug.
     * @param int $opportunityId The claimed opportunity.
     * @param InboundHeldOrder $held The released order.
     * @return bool Whether a sale was recorded.
     */
    protected function credit(string $slug, int $opportunityId, InboundHeldOrder $held): bool
    {
        // The typed lines the webhook built when it held the order. A row
        // held before lines were kept is credited as one line, as it was.
        $details = $held->getOrderLines() ?? $this->commerce->buildOrderDetails($held->getAmount(), (string) $held->getCurrency());

        // Owners as they stand when the order is credited, as the webhook
        // stamps them when it records an order straight away: the owners of
        // the Property's products, which the claim's storefront key named.
        if ($this->owners !== null) {
            $details = $this->owners->withOwners($this->types->source($slug), $details);
        }

        // The same limit the webhook puts on a sale. The order was held after
        // it passed signature checks, so this only guards the arithmetic.
        if (SaleLineLimits::problemWith($details) !== null) {
            return false;
        }

        if ($held->getCustomerId() !== null) {
            $this->commerce->rememberCustomerOpportunity($held->getCustomerId(), $opportunityId, $this->types->customer($slug));
        }

        $sale = new SaleTriggered(
            $opportunityId,
            $details,
            $slug,
            $held->getExternalId(),
            $this->types->order($slug)
        );

        if ($this->coupons !== null && $held->getCouponCodes() !== []) {
            $this->coupons->ingest($sale, $held->getCouponCodes(), $slug);
        } else {
            $this->sales->ingest($sale);
        }

        return true;
    }

    /**
     * @param string $slug
     * @return bool Whether the source takes order claims from a checkout script.
     */
    protected function takesClaims(string $slug): bool
    {
        $source = $this->sources->get($slug);
        $storefront = $source instanceof SupportsStorefrontVisits ? $source->getStorefront() : null;

        return $storefront !== null && $storefront->takesClaims();
    }

    protected function reply(bool $claimed, bool $credited): Response
    {
        return $this->response->setJson([
            'claimed' => $claimed,
            'credited' => $credited,
        ])->setStatus(200);
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/storefront/{sourceSlug}/{storefrontKey}/orders';
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Post;
    }
}

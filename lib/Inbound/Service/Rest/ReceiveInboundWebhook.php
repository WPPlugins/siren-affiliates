<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Inbound\Service\Services\InboundCouponStore;
use Siren\Inbound\Service\Services\OrderCouponService;
use Siren\Commerce\Events\PartialRefundReceived;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Models\InboundWebhookResult;
use Siren\Transactions\Core\Services\TransactionCompletionService;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Conversions\Core\Services\CouponSaleAnswer;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Services\CurrencyAmountService;
use Siren\Validations\Core\SaleLineLimits;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\EngineActivity\Core\Exceptions\PausedIngestRefusedException;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\EngineActivity\Core\Interfaces\ReplaysPausedIngests;
use Siren\EngineActivity\Core\Models\PausedIngest;
use Siren\EngineActivity\Core\Support\ReplayedRequest;
use Siren\Inbound\Core\Interfaces\InboundSourceStrategy;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Core\Models\InboundTestDelivery;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Core\Interfaces\InboundRequestAuthMiddleware;
use Siren\Inbound\Core\Interfaces\SupportsTestMode;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Inbound\Service\Services\InboundTestModeService;
use Siren\Inbound\Service\Services\InboundDeliveryReceiptService;
use Siren\Inbound\Core\Interfaces\ReportsDeliveries;
use Siren\Inbound\Core\Models\InboundDeliveryReceipt;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * POST /inbound/{sourceSlug}/{token} — receives webhooks pushed by external platforms.
 *
 * This endpoint is called by the external platform (e.g., Stripe), which
 * cannot send Siren API keys — authentication happens in two layers instead:
 *
 * 1. The platform-bound InboundRequestAuthMiddleware resolves the org that
 *    owns {token} and sets the tenant context (404 for unknown tokens).
 * 2. The source strategy verifies the platform's own signature scheme with
 *    the org's stored signing secret (400 on mismatch).
 *
 * Verified payloads are mapped into Siren domain events. A sale is ingested
 * the way a REST-ingested sale is, so a replayed or concurrent delivery of
 * one order records and announces it once. Other events are broadcast
 * through the EventStrategy. A renewal is paid when the platform reports it,
 * so once it is recorded its transaction is announced as complete, as a
 * sale's is. A sale that starts a subscription is remembered under the
 * subscription id once it is recorded, so the renewals can find it. Payloads
 * that map to nothing (unknown event
 * types, duplicates, missing attribution) are acknowledged with 200 so the
 * platform stops retrying. A sale whose amounts are outside the limits in
 * {@see \Siren\Validations\Core\Limits} is refused with 400 and nothing is
 * recorded.
 *
 * Test mode. A source that supports it ({@see SupportsTestMode}) can have a
 * second connection with its own {token} and secret. The token says which
 * connection a delivery reached, and the payload's own mode flag must agree:
 *
 * - A test delivery on the test connection is recorded as a test, the way
 *   an admin's test sale is ({@see TestSaleContext}). It takes the live
 *   path, so a sale, renewal or refund makes a transaction, conversions and
 *   rewards, and a product or promotion code makes a store record. All of it
 *   is marked as a test: the rewards are held and never paid, and nothing
 *   counts toward usage or reports or leaves Siren as a webhook or an email.
 *   Its orders, customers, products and codes are kept under the source's
 *   test integration, such as `stripe_test`, so a test order never meets a
 *   live one with the same id and a live renewal never finds a test sale.
 *   The delivery is also logged on the Test mode tab, linked to what it
 *   recorded. A test delivery is always answered with 200.
 * - A test delivery on the live connection is refused with 200 and nothing
 *   recorded as a sale. The refusal shows in the test-mode log.
 * - A live delivery on the test connection is refused the same way, so a
 *   real sale is never filed as a test.
 *
 * Delivery receipts. A source that reports its deliveries
 * ({@see ReportsDeliveries}) has each verified delivery noted on its
 * connection, by event type and sending store, before anything is read from
 * it, so a setup screen can tick each webhook as it starts working. When
 * such a source also acknowledges refused deliveries, as Shopify does
 * because it deletes a webhook whose deliveries keep failing, a delivery
 * that arrives before the signing key is saved, or whose signature does not
 * match, is answered with 200, records nothing, and is noted on the
 * connection as refused. Any other source keeps the 404 and 400 answers
 * described above. An unknown token is always a 404.
 *
 * Coupons. A sale that carries coupon codes raises each one as a coupon use
 * on its opportunity before the sale is ingested, as WordPress raises a
 * coupon applied at checkout. Those uses, and an opportunity the source
 * opened for a collaborator's coupon, are written in a unit of work of their
 * own. It is undone when another delivery recorded the order first, and,
 * for an opportunity opened for the coupon, when nothing was recorded on it,
 * so a repeat never engages anyone twice
 * ({@see OrderCouponService::keepsCouponUses()}).
 *
 * Paused engine. While the org's engine is paused, a verified delivery is
 * queued and answered with 200 and `queued: true`, so the platform does not
 * retry it and give up. It is processed in arrival order once the engine
 * resumes ({@see PausedIngestQueue}). Only when the queue is full does a
 * paused org answer 429, as it always did. Signatures are checked before a
 * delivery is queued, since the replay cannot check a timestamped signature
 * again.
 *
 * @see \Siren\Inbound\Core\Interfaces\InboundSourceStrategy
 * @see \Siren\Events\Service\Rest\IngestEvent For the API-key ingestion path.
 */
class ReceiveInboundWebhook implements Controller, HasMiddleware, RunsInUnitOfWork, ReplaysPausedIngests
{
    protected Response $response;
    protected InboundSourceProviderService $sources;
    protected InboundConnectionService $connections;
    protected EventStrategy $eventStrategy;
    protected InboundRequestAuthMiddleware $authMiddleware;
    protected EngineGate $engineGate;
    protected SaleIngestion $sales;
    protected ?CurrencyProviderService $currencies;
    protected CurrencyAmountService $amounts;
    protected InboundTestModeService $testMode;
    protected PausedIngestQueue $pausedEvents;
    protected ?CommerceMappingService $commerce;
    protected ?TransactionCompletionService $completion;
    protected ?UnitOfWork $unitOfWork;
    protected ?InboundCouponStore $couponStore;

    /**
     * @param CommerceMappingService|null $commerce Remembers a sale under its subscription id. The container always supplies it.
     * @param TransactionCompletionService|null $completion Completes a recorded renewal. The container always supplies it.
     * @param UnitOfWork|null $unitOfWork Undoes writes that belong to no newly recorded sale. The container always supplies it. Without it they are kept.
     * @param InboundCouponStore|null $couponStore Keeps coupon lookups to the delivery's store. The container always supplies it.
     * @param TestSaleContext|null $testSales Records a test-mode delivery as a test. The container always supplies it. Without it a test delivery is only logged.
     * @param InboundDeliveryReceiptService|null $receipts Notes what reached each connection. The container always supplies it. Without it nothing is noted.
     */
    public function __construct(
        Response                     $response,
        InboundSourceProviderService $sources,
        InboundConnectionService     $connections,
        EventStrategy                $eventStrategy,
        InboundRequestAuthMiddleware $authMiddleware,
        EngineGate                   $engineGate,
        SaleIngestion         $sales,
        InboundTestModeService       $testMode,
        PausedIngestQueue             $pausedEvents,
        ?CommerceMappingService       $commerce = null,
        ?TransactionCompletionService $completion = null,
        ?UnitOfWork                   $unitOfWork = null,
        ?InboundCouponStore           $couponStore = null,
        protected ?InboundPropertyContext $propertyContext = null,
        ?CurrencyProviderService      $currencies = null,
        ?CurrencyAmountService        $amounts = null,
        protected ?TestSaleContext    $testSales = null,
        protected ?InboundDeliveryReceiptService $receipts = null
    ) {
        $this->currencies = $currencies;
        $this->amounts = $amounts ?? new CurrencyAmountService();
        $this->couponStore = $couponStore;
        $this->unitOfWork = $unitOfWork;
        $this->commerce = $commerce;
        $this->completion = $completion;
        $this->pausedEvents = $pausedEvents;
        $this->sales = $sales;
        $this->testMode = $testMode;
        $this->response = $response;
        $this->sources = $sources;
        $this->connections = $connections;
        $this->eventStrategy = $eventStrategy;
        $this->authMiddleware = $authMiddleware;
        $this->engineGate = $engineGate;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->authMiddleware,
        ];
    }

    /**
     * Handles an inbound webhook delivery.
     *
     * @param Request $request The HTTP request.
     * @return Response The HTTP response.
     */
    public function getResponse(Request $request): Response
    {
        $slug = (string) $request->getParam('sourceSlug');
        $strategy = $this->sources->get($slug);

        if (!$strategy) {
            return $this->response->setError('Unknown inbound source.', 404);
        }

        $connection = $this->connectionFor($slug, $strategy, $request);

        if (!$connection) {
            return $this->response->setError('Inbound source is not configured.', 404);
        }

        if ($connection->getSigningSecret() === '') {
            return $this->refuseUnverified($strategy, $connection, $request, InboundDeliveryReceipt::REFUSED_NO_KEY, 'Inbound source is not configured.', 404);
        }

        if (!$strategy->verifySignature($request, $connection->getSigningSecret())) {
            return $this->refuseUnverified($strategy, $connection, $request, InboundDeliveryReceipt::REFUSED_SIGNATURE, 'Invalid signature.', 400);
        }

        $this->noteVerified($strategy, $connection, $request);

        // Usage standing gates NEW engine work only. Auth middleware has
        // already resolved the tenant from {token}, and the signature is
        // verified. A paused org's delivery is queued and acknowledged, so
        // the platform does not retry it until it gives up. Only when the
        // queue cannot take it does the platform get the 429 that makes it
        // redeliver later.
        if ($this->pausedEvents->mustQueue()) {
            if ($this->pausedEvents->hasRoom() && $this->pausedEvents->queue(PausedIngest::KIND_WEBHOOK, $request) !== null) {
                return $this->response->setJson([
                    'received' => true,
                    'queued' => true,
                    'events' => 0,
                ])->setStatus(200);
            }

            if (!$this->engineGate->isOpen()) {
                return $this->response->setError($this->engineGate->closedReason(), 429);
            }
        }

        return $this->receiveVerified($slug, $strategy, $connection, $request);
    }

    /**
     * Refuses a delivery whose signature could not be checked or did not match.
     *
     * Nothing is read from it. A source that acknowledges refused deliveries
     * ({@see ReportsDeliveries::acknowledgesRefusedDeliveries()}) gets 200,
     * so the platform keeps the webhook, and the connection notes the
     * refusal for its setup screen. Any other source gets the error, as it
     * always did.
     *
     * @param InboundSourceStrategy $strategy The source.
     * @param InboundConnection $connection The connection the delivery reached.
     * @param Request $request The delivery.
     * @param string $reason One of the InboundDeliveryReceipt::REFUSED_ constants.
     * @param string $message What the error says.
     * @param int $status The error status for a source that does not acknowledge refusals.
     * @return Response
     */
    protected function refuseUnverified(InboundSourceStrategy $strategy, InboundConnection $connection, Request $request, string $reason, string $message, int $status): Response
    {
        if (!$strategy instanceof ReportsDeliveries || !$strategy->acknowledgesRefusedDeliveries()) {
            return $this->response->setError($message, $status);
        }

        $this->receipts?->recordRefused(
            $connection,
            $strategy->deliveryTopic($request),
            $strategy->deliverySender($request),
            $reason
        );

        return $this->response->setJson([
            'received' => true,
            'events' => 0,
            'ignored' => $message . ' Nothing was recorded.',
        ])->setStatus(200);
    }

    /**
     * Notes a delivery whose signature matched, before anything can ignore
     * its payload, so its event type ticks on the setup screen.
     */
    protected function noteVerified(InboundSourceStrategy $strategy, InboundConnection $connection, Request $request): void
    {
        if ($this->receipts === null || !$strategy instanceof ReportsDeliveries) {
            return;
        }

        $topic = $strategy->deliveryTopic($request);

        if ($topic !== null) {
            $this->receipts->recordVerified($connection, $topic, $strategy->deliverySender($request));
        }
    }

    /**
     * Processes a delivered webhook that was queued while the engine was paused.
     *
     * Its signature was verified when it arrived. A source or connection
     * removed since, or a sale outside the limits, is refused as it would
     * have been live.
     *
     * @inheritDoc
     */
    public function replayPausedIngest(PausedIngest $event): void
    {
        // The worker replays many orgs' deliveries in one process. The
        // Property this delivery names must not outlive it.
        if ($this->propertyContext !== null) {
            $this->propertyContext->runFor(null, fn() => $this->replay($event));

            return;
        }

        $this->replay($event);
    }

    /**
     * @throws PausedIngestRefusedException
     */
    protected function replay(PausedIngest $event): void
    {
        $request = ReplayedRequest::fromPausedEvent($event);
        $slug = (string) $request->getParam('sourceSlug');
        $strategy = $this->sources->get($slug);
        $connection = $strategy ? $this->connectionFor($slug, $strategy, $request) : null;

        if (!$strategy || !$connection) {
            throw new PausedIngestRefusedException(\esc_html('The ' . $slug . ' connection this delivery arrived on no longer exists.'));
        }

        $response = $this->receiveVerified($slug, $strategy, $connection, $request);

        if ($response->getStatus() >= 400) {
            throw new PausedIngestRefusedException(\esc_html((string) ($response->getErrorMessage() ?? 'The delivery was refused.')));
        }
    }

    /**
     * The connection a delivery reached: the one its token names. A source
     * without test mode only ever matches its live connection.
     *
     * The connection's Property becomes the Property of the rest of the
     * delivery. The auth middleware has already said so for a live request. A
     * replay of a delivery that was queued runs without that middleware.
     *
     * @param string $slug The source slug.
     * @param InboundSourceStrategy $strategy The source.
     * @param Request $request The delivery.
     * @return InboundConnection|null
     */
    protected function connectionFor(string $slug, InboundSourceStrategy $strategy, Request $request): ?InboundConnection
    {
        $connection = $this->connections->getConnectionForToken(
            $slug,
            (string) $request->getParam('token'),
            $strategy instanceof SupportsTestMode && $strategy->supportsTestMode()
        );

        if ($connection !== null) {
            $this->propertyContext?->set($connection->getPropertyId());
        }

        return $connection;
    }

    /**
     * Records a delivery whose signature has been verified.
     *
     * @param string $slug The source slug.
     * @param InboundSourceStrategy $strategy The source.
     * @param InboundConnection $connection The connection the delivery reached.
     * @param Request $request The delivery.
     * @return Response
     */
    protected function receiveVerified(string $slug, InboundSourceStrategy $strategy, InboundConnection $connection, Request $request): Response
    {
        if ($strategy instanceof SupportsTestMode && $strategy->supportsTestMode()) {
            $live = $strategy->isLiveMode($request);

            if ($connection->isTest()) {
                return $this->receiveTest($slug, $strategy, $request, $live);
            }

            if ($live === false) {
                return $this->refuse(
                    $slug,
                    $strategy,
                    $request,
                    'Test-mode event sent to the live endpoint. Nothing was recorded.'
                );
            }
        }

        // Coupon codes on the order are looked up as this store's only.
        $record = fn(): array => $this->couponStore === null
            ? $this->record($strategy, $request)
            : $this->couponStore->runFor($slug, fn(): array => $this->record($strategy, $request));

        if ($this->unitOfWork === null) {
            return $record()['response'];
        }

        return $this->unitOfWork->run(
            $record,
            fn(array $recorded): bool => $this->keeps($recorded)
        )['response'];
    }

    /**
     * Maps a verified live delivery to events, records them, and answers the platform.
     *
     * @param InboundSourceStrategy $strategy The source.
     * @param Request $request The delivery.
     * @return array{response: Response, result: InboundWebhookResult|null, saleStatus: string|null}
     */
    protected function record(InboundSourceStrategy $strategy, Request $request): array
    {
        $recorded = $this->recordEvents($strategy, $request);

        if ($recorded['refusal'] !== null) {
            return [
                'response' => $this->response->setError($recorded['refusal'], 400),
                'result' => $recorded['result'],
                'saleStatus' => null,
            ];
        }

        return [
            'response' => $this->response->setJson([
                'received' => true,
                'events' => count($recorded['result']->getEvents()),
                // A sale nobody referred is still an event, and credits no one.
                'credited' => count(array_filter(
                    $recorded['result']->getEvents(),
                    static fn (object $event): bool => $event instanceof RenewalTriggered
                        || ($event instanceof SaleTriggered && $event->getOpportunityId() !== null)
                )),
            ])->setStatus(200),
            'result' => $recorded['result'],
            'saleStatus' => $recorded['saleStatus'],
        ];
    }

    /**
     * Maps a verified delivery to events and records them.
     *
     * Says what was recorded, so a test delivery's log can link to it: the
     * transaction a sale or renewal recorded, or the one a refund reversed.
     *
     * @param InboundSourceStrategy $strategy The source.
     * @param Request $request The delivery.
     * @return array{refusal: string|null, result: InboundWebhookResult, saleStatus: string|null, transactionId: int|null, outcome: string|null, message: string|null}
     */
    protected function recordEvents(InboundSourceStrategy $strategy, Request $request): array
    {
        $result = $strategy->mapToEvents($request);
        $saleStatus = null;
        $transactionId = null;
        $outcome = null;
        $message = $result->getEvents() === [] ? $result->getNote() : null;

        // The same limits the event route puts on a sale. The amounts here
        // come from another platform's payload, and a number too large for
        // reward maths must not be recorded. The whole delivery is refused
        // before anything is raised, so nothing is written.
        foreach ($result->getEvents() as $event) {
            if ($event instanceof SaleTriggered || $event instanceof RenewalTriggered) {
                // Each line is held to the limit of its own currency, as on
                // the event route. A line that names none is in the org's
                // default currency.
                $problem = SaleLineLimits::problemWith(
                    $event->getTransactionDetails(),
                    $this->currencies === null
                        ? null
                        : fn(string $units) => $this->amounts->maxStored($this->currencies->resolveCurrency($units))
                );

                if ($problem !== null) {
                    return [
                        'refusal' => $problem . ' Nothing was recorded.',
                        'result' => $result,
                        'saleStatus' => null,
                        'transactionId' => null,
                        'outcome' => null,
                        'message' => $problem . ' Nothing was recorded.',
                    ];
                }
            }
        }

        foreach ($result->getEvents() as $event) {
            // A sale goes through the same ingestion the event route uses.
            // It claims the order before it raises anything, so when two
            // deliveries of one order arrive together, one records the sale
            // and announces it complete, and the other does nothing. Raising
            // the sale here and then completing whatever transaction the
            // order had announced completion from both.
            //
            // An inbound source only reports a sale once it is paid, so
            // ingestion announces the transaction as complete once it is
            // recorded. That applies program auto-approval and fires the
            // transaction.completed webhook.
            if ($event instanceof SaleTriggered) {
                $ingested = $this->sales->ingest($event);

                // An opportunity opened for a coupon stays only with a sale
                // a program takes.
                if ($result->isOpenedForCoupon()) {
                    $ingested = CouponSaleAnswer::afterCouponWrites($ingested);
                }

                $saleStatus = $ingested['status'];
                $transactionId = $ingested['transactionId'] ?? null;
                $outcome = InboundTestDelivery::OUTCOME_SALE;
                // Anything but an awarded conversion says what came of it.
                $said = Arr::get($ingested, 'message');
                $message = $saleStatus === SaleIngestion::STATUS_CREATED || !is_string($said) ? null : $said;
                $this->rememberSale($result, $transactionId);

                continue;
            }

            if ($event instanceof RenewalTriggered) {
                $transactionId = $this->renew($event);
                $outcome = InboundTestDelivery::OUTCOME_RENEWAL;

                continue;
            }

            if ($event instanceof RefundTriggered || $event instanceof PartialRefundReceived) {
                $transactionId = $event->getTransaction()->getId();
                $outcome = InboundTestDelivery::OUTCOME_REFUND;
            }

            $this->eventStrategy->broadcast($event);
        }

        return [
            'refusal' => null,
            'result' => $result,
            'saleStatus' => $saleStatus,
            'transactionId' => $transactionId,
            'outcome' => $outcome,
            'message' => $message,
        ];
    }

    /**
     * Whether a recorded delivery's writes are kept.
     *
     * An error answer keeps nothing, as the request's own unit of work
     * would. A delivery that raised coupon uses keeps them only with its sale
     * ({@see OrderCouponService::keepsCouponUses()}). An opportunity opened
     * for a product owner is also undone when no program records its sale.
     * Any other delivery is kept as it always was.
     *
     * @param array{response: Response, result: InboundWebhookResult|null, saleStatus: string|null} $recorded
     */
    protected function keeps(array $recorded): bool
    {
        return $recorded['response']->getStatus() < 400
            && self::keepsWrites($recorded['result'], $recorded['saleStatus']);
    }

    /**
     * Whether a delivery that recorded without an error keeps its writes.
     */
    protected static function keepsWrites(?InboundWebhookResult $result, ?string $saleStatus): bool
    {
        if ($result !== null && $result->isOpenedForProductOwner()) {
            return in_array($saleStatus, [SaleIngestion::STATUS_CREATED, SaleIngestion::STATUS_RECORDED], true);
        }

        return self::keepsCouponUses($result, $saleStatus);
    }

    /**
     * Whether a delivery that recorded without an error keeps its writes:
     * always, unless it raised coupon uses, which stay only with their sale.
     */
    protected static function keepsCouponUses(?InboundWebhookResult $result, ?string $saleStatus): bool
    {
        if ($result === null || !$result->appliesCoupons()) {
            return true;
        }

        return OrderCouponService::keepsCouponUses($saleStatus, $result->isOpenedForCoupon());
    }

    /**
     * Remembers a recorded sale under the other ids its result names, such as a subscription id.
     *
     * @param InboundWebhookResult $result The mapped delivery.
     * @param int|null $transactionId The sale's transaction, or null when nothing was recorded.
     */
    protected function rememberSale(InboundWebhookResult $result, ?int $transactionId): void
    {
        if ($transactionId === null || $this->commerce === null) {
            return;
        }

        foreach ($result->getSaleAliases() as $alias) {
            $this->commerce->rememberTransactionAs($transactionId, $alias['externalId'], $alias['externalType']);
        }
    }

    /**
     * Raises a renewal and, once it is recorded, announces its transaction complete.
     *
     * The platform reports a renewal once it is paid, as it reports a sale,
     * so the renewal's transaction is complete as soon as it exists. That
     * applies a program's auto-approval to the renewal's commission and fires
     * the `transaction.completed` webhook. A renewal another delivery already
     * recorded is not completed a second time.
     *
     * @return int|null The renewal's transaction, when it can be read.
     */
    protected function renew(RenewalTriggered $renewal): ?int
    {
        $recordedBefore = $this->completion?->findByBinding($renewal->getBindingId(), $renewal->getBindingDataType());

        $this->eventStrategy->broadcast($renewal);

        if ($this->completion === null) {
            return null;
        }

        if ($recordedBefore !== null) {
            return $recordedBefore->getId();
        }

        return $this->completion->completeForBinding($renewal->getBindingId(), $renewal->getBindingDataType())?->getId();
    }

    /**
     * Handles a delivery on the test connection: recorded as a test, or refused.
     *
     * @param string $slug The source slug.
     * @param InboundSourceStrategy&SupportsTestMode $strategy The source.
     * @param Request $request The verified request.
     * @param bool|null $live The payload's mode flag.
     * @return Response
     */
    protected function receiveTest(string $slug, InboundSourceStrategy&SupportsTestMode $strategy, Request $request, ?bool $live): Response
    {
        // Only a delivery that says it is a test is treated as one. A live
        // event, or one that does not say, is refused rather than guessed at.
        if ($live !== false) {
            return $this->refuse(
                $slug,
                $strategy,
                $request,
                'Live event sent to the test-mode endpoint. Nothing was recorded.'
            );
        }

        $testSales = $this->testSales;
        $event = $this->testMode->record(
            $slug,
            $strategy,
            $request,
            $testSales === null ? null : fn(): array => $testSales->run(fn(): array => $this->recordTest($slug, $strategy, $request))
        );

        return $this->response->setJson([
            'received' => true,
            'events' => 0,
            'test' => true,
            'outcome' => $event->getOutcome(),
        ])->setStatus(200);
    }

    /**
     * Records a test delivery the way a live one is recorded. The caller runs
     * it as a test, so every record it makes is marked as one and kept under
     * the source's test integration.
     *
     * Its writes are undone, as a live delivery's are, when it is refused or
     * its coupon uses or product-owner opportunity belong to no newly
     * recorded sale. The delivery is still logged.
     *
     * @return array{transactionId: int|null, outcome: string|null, note: string|null}
     */
    protected function recordTest(string $slug, InboundSourceStrategy $strategy, Request $request): array
    {
        $store = TestSaleContext::testIntegration($slug);
        $record = fn(): array => $this->couponStore === null
            ? $this->recordEvents($strategy, $request)
            : $this->couponStore->runFor($store, fn(): array => $this->recordEvents($strategy, $request));

        $recorded = $this->unitOfWork === null
            ? $record()
            : $this->unitOfWork->run(
                $record,
                fn(array $recorded): bool => $recorded['refusal'] === null && self::keepsWrites($recorded['result'], $recorded['saleStatus'])
            );

        if ($recorded['refusal'] !== null) {
            return ['transactionId' => null, 'outcome' => null, 'note' => $recorded['refusal']];
        }

        return [
            'transactionId' => $recorded['transactionId'],
            'outcome' => $recorded['outcome'],
            'note' => $recorded['message'],
        ];
    }

    /**
     * Refuses a delivery that arrived in the wrong mode.
     *
     * Answers 200 so the platform does not retry a delivery that can never
     * be accepted, and notes it in the test-mode log so the merchant sees it.
     *
     * @param string $slug The source slug.
     * @param SupportsTestMode $strategy The source.
     * @param Request $request The verified request.
     * @param string $note Why it was refused.
     * @return Response
     */
    protected function refuse(string $slug, SupportsTestMode $strategy, Request $request, string $note): Response
    {
        $this->testMode->recordRefused($slug, $strategy, $request, $note);

        return $this->response->setJson([
            'received' => true,
            'events' => 0,
            'ignored' => $note,
        ])->setStatus(200);
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/inbound/{sourceSlug}/{token}';
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Post;
    }
}

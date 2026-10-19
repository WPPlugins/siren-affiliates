<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Models\InboundWebhookResult;
use Siren\Transactions\Core\Services\TransactionCompletionService;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Validations\Core\SaleLineLimits;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\EngineActivity\Core\Exceptions\PausedIngestRefusedException;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\EngineActivity\Core\Interfaces\ReplaysPausedIngests;
use Siren\EngineActivity\Core\Models\PausedIngest;
use Siren\EngineActivity\Core\Support\ReplayedRequest;
use Siren\Inbound\Core\Interfaces\InboundSourceStrategy;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Core\Interfaces\InboundRequestAuthMiddleware;
use Siren\Inbound\Core\Interfaces\SupportsTestMode;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Inbound\Service\Services\InboundTestModeService;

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
 * - A test delivery on the test connection is a dry run. It is previewed
 *   and recorded as a test event, and nothing else is written or raised, so
 *   it never reaches sales, conversions, obligations, payouts, reports, or
 *   usage.
 * - A test delivery on the live connection is refused with 200 and nothing
 *   recorded as a sale. The refusal shows in the test-mode log.
 * - A live delivery on the test connection is refused the same way, so a
 *   real sale is never filed as a test.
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
    protected InboundTestModeService $testMode;
    protected PausedIngestQueue $pausedEvents;
    protected ?CommerceMappingService $commerce;
    protected ?TransactionCompletionService $completion;

    /**
     * @param CommerceMappingService|null $commerce Remembers a sale under its subscription id. The container always supplies it.
     * @param TransactionCompletionService|null $completion Completes a recorded renewal. The container always supplies it.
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
        ?TransactionCompletionService $completion = null
    ) {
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

        if (!$connection || $connection->getSigningSecret() === '') {
            return $this->response->setError('Inbound source is not configured.', 404);
        }

        if (!$strategy->verifySignature($request, $connection->getSigningSecret())) {
            return $this->response->setError('Invalid signature.', 400);
        }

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
     * The connection a delivery reached: the one its token names for a source
     * with test mode, else the source's only connection.
     *
     * @param string $slug The source slug.
     * @param InboundSourceStrategy $strategy The source.
     * @param Request $request The delivery.
     * @return InboundConnection|null
     */
    protected function connectionFor(string $slug, InboundSourceStrategy $strategy, Request $request): ?InboundConnection
    {
        return $strategy instanceof SupportsTestMode && $strategy->supportsTestMode()
            ? $this->connections->getConnectionForToken($slug, (string) $request->getParam('token'), true)
            : $this->connections->getConnection($slug);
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

        $result = $strategy->mapToEvents($request);

        // The same limits the event route puts on a sale. The amounts here
        // come from another platform's payload, and a number too large for
        // reward maths must not be recorded. The whole delivery is refused
        // before anything is raised, so nothing is written.
        foreach ($result->getEvents() as $event) {
            if ($event instanceof SaleTriggered || $event instanceof RenewalTriggered) {
                $problem = SaleLineLimits::problemWith($event->getTransactionDetails());

                if ($problem !== null) {
                    return $this->response->setError($problem . ' Nothing was recorded.', 400);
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
                $this->rememberSale($result, $ingested['transactionId'] ?? null);

                continue;
            }

            if ($event instanceof RenewalTriggered) {
                $this->renew($event);

                continue;
            }

            $this->eventStrategy->broadcast($event);
        }

        return $this->response->setJson([
            'received' => true,
            'events' => count($result->getEvents()),
        ])->setStatus(200);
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
     */
    protected function renew(RenewalTriggered $renewal): void
    {
        $recordedBefore = $this->completion?->findByBinding($renewal->getBindingId(), $renewal->getBindingDataType());

        $this->eventStrategy->broadcast($renewal);

        if ($this->completion === null || $recordedBefore !== null) {
            return;
        }

        $this->completion->completeForBinding($renewal->getBindingId(), $renewal->getBindingDataType());
    }

    /**
     * Handles a delivery on the test connection: a dry run, or a refusal.
     *
     * @param string $slug The source slug.
     * @param SupportsTestMode $strategy The source.
     * @param Request $request The verified request.
     * @param bool|null $live The payload's mode flag.
     * @return Response
     */
    protected function receiveTest(string $slug, SupportsTestMode $strategy, Request $request, ?bool $live): Response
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

        $event = $this->testMode->record($slug, $strategy, $request);

        return $this->response->setJson([
            'received' => true,
            'events' => 0,
            'test' => true,
            'outcome' => $event->getOutcome(),
        ])->setStatus(200);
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

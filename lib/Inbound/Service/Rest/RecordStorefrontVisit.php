<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\EngineActivity\Core\Exceptions\PausedIngestRefusedException;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\EngineActivity\Core\Interfaces\ReplaysPausedIngests;
use Siren\EngineActivity\Core\Models\PausedIngest;
use Siren\EngineActivity\Core\Support\ReplayedRequest;
use Siren\Opportunities\Service\Services\VisitOpportunityReservation;
use Siren\Inbound\Core\Interfaces\StorefrontVisitGuard;
use Siren\Inbound\Core\Interfaces\SupportsStorefrontVisits;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Inbound\Service\Services\StorefrontAttributionWindow;
use Siren\Inbound\Core\Interfaces\SiteCheckVisits;
use Siren\Inbound\Core\Models\SiteCheck;
use Siren\Inbound\Service\Services\SiteCheckService;
use Siren\Inbound\Service\Services\StorefrontVisitRecorder;
use Siren\Inbound\Service\Services\StorefrontVisitTokenService;

/**
 * POST /storefront/{sourceSlug}/{storefrontKey}/visits records a referral visit from a hosted storefront.
 *
 * Shopify, and a website that sells through Stripe, run no Siren code on the
 * server, so the snippet the merchant pastes into their theme or website
 * calls this endpoint from the shopper's browser when a page opens with a
 * referral code. The visit is recorded exactly as a `site-visited` event from
 * the API is recorded, and the response hands back the signed visit token
 * for the snippet to pass on as the source's tracking attribute: a Shopify
 * cart attribute, or a Stripe Checkout Session's `client_reference_id`. The
 * paid-order webhook reads it back from there.
 *
 * Body: { ref, visitToken? }
 *
 * - `ref` is the collaborator's tracking code from the referral link. It is
 *   the only way to name a collaborator here. A numeric collaborator id, a
 *   platform user id, and every other field the API accepts are ignored.
 * - `visitToken` is the token an earlier visit from this browser returned.
 *   When it verifies, the visit adds to that opportunity, the way a returning
 *   WordPress visitor's cookie does. A bare opportunity id is never trusted
 *   ({@see \Siren\Inbound\Core\Interfaces\StorefrontVisitGuard}).
 *
 * Response: { recorded, opportunityId, visitToken, attribute, attributionWindowDays }.
 * `attributionWindowDays` is how long the snippet keeps the token, from the
 * org's programs ({@see StorefrontAttributionWindow}). A code that
 * names no active collaborator records nothing and answers 200 with
 * `recorded: false`, saying no more than that, so the endpoint does not
 * describe the org's collaborators to the public.
 *
 * The key is public by design. What keeps the endpoint safe is that it can
 * only record a visit for a real, active collaborator's public tracking code,
 * at a rate the platform guard limits per client and per org.
 *
 * While the org's engine is paused, a visit for an active collaborator is
 * queued and answered with 202 and `queued: true`. The opportunity it will
 * be recorded on is settled now, and its id and visit token are returned as
 * for a recorded visit, so the snippet writes the cart attribute and the
 * order is still credited once the visit replays. `recorded` is true in that
 * answer because snippets already in merchants' themes keep the token only
 * when it is. See {@see PausedIngestQueue}.
 *
 * A one-time check code (`siren-check-…`) is never looked up as a
 * collaborator's code. Setup opens the merchant's site with one to prove the
 * snippet runs ({@see SiteCheckService}). It opens a test opportunity, notes
 * the page's Origin, and answers like a recorded visit with `check: true` and
 * a one-day window, so the token leaves the shopper's browser within a day.
 * Opening a test opportunity is not engine work, so a paused org answers it
 * the same way. A code that is unknown, used up or expired answers
 * `recorded: false`.
 *
 * @see \Siren\Inbound\Service\Services\StorefrontVisitRecorder
 * @see \Siren\Inbound\Service\Services\StorefrontVisitTokenService
 */
class RecordStorefrontVisit implements Controller, HasMiddleware, HasValidations, ReplaysPausedIngests
{
    protected Response $response;
    protected StorefrontVisitGuard $guard;
    protected InboundSourceProviderService $sources;
    protected StorefrontVisitRecorder $visits;
    protected StorefrontVisitTokenService $tokens;
    protected EngineGate $engineGate;
    protected PausedIngestQueue $pausedEvents;
    protected VisitOpportunityReservation $visitOpportunities;
    protected UnitOfWork $unitOfWork;
    protected ?StorefrontAttributionWindow $attributionWindow;
    protected ?SiteCheckVisits $siteChecks;

    /**
     * @param StorefrontAttributionWindow|null $attributionWindow How long the snippet keeps the token. The container always supplies it.
     * @param SiteCheckVisits|null $siteChecks Records visits that use a check code. The container always supplies it.
     */
    public function __construct(
        Response                     $response,
        StorefrontVisitGuard         $guard,
        InboundSourceProviderService $sources,
        StorefrontVisitRecorder      $visits,
        StorefrontVisitTokenService  $tokens,
        EngineGate                   $engineGate,
        PausedIngestQueue             $pausedEvents,
        VisitOpportunityReservation  $visitOpportunities,
        UnitOfWork                   $unitOfWork,
        ?StorefrontAttributionWindow $attributionWindow = null,
        ?SiteCheckVisits             $siteChecks = null
    ) {
        $this->attributionWindow = $attributionWindow;
        $this->siteChecks = $siteChecks;
        $this->pausedEvents = $pausedEvents;
        $this->visitOpportunities = $visitOpportunities;
        $this->unitOfWork = $unitOfWork;
        $this->response = $response;
        $this->guard = $guard;
        $this->sources = $sources;
        $this->visits = $visits;
        $this->tokens = $tokens;
        $this->engineGate = $engineGate;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->guard,
            new ValidationMiddleware($this),
        ];
    }

    /** @inheritDoc */
    public function getValidations(): array
    {
        return [
            'ref' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::String)),
        ];
    }

    /**
     * Records the visit.
     *
     * @param Request $request The HTTP request.
     * @return Response
     * @throws DatastoreErrorException When the visit could not be saved.
     */
    public function getResponse(Request $request): Response
    {
        $slug = (string) $request->getParam('sourceSlug');
        $attribute = $this->attributeFor($slug);

        if ($attribute === null) {
            return $this->response->setError('Not found.', 404);
        }

        $ref = $request->getParam('ref');

        if (!$this->visits->isPlausibleCode($ref)) {
            return $this->response->setError('A referral code is required.', 400);
        }

        if (SiteCheck::isCheckCode($ref)) {
            return $this->check($slug, $attribute, (string) $ref, $request);
        }

        // Usage standing gates new engine work only. The guard has already
        // resolved the tenant from the storefront key. A paused org's visit
        // is queued. Only when the queue cannot take it does the shopper's
        // browser get the 429.
        if ($this->pausedEvents->mustQueue()) {
            $queued = $this->pausedEvents->hasRoom() ? $this->queue($slug, $attribute, (string) $ref, $request) : null;

            if ($queued !== null) {
                return $queued;
            }

            if (!$this->engineGate->isOpen()) {
                return $this->response->setError($this->engineGate->closedReason(), 429);
            }
        }

        // Only the tracking code is read. A collaborator id, a platform user
        // id, and every other field the API accepts are ignored here.
        $opportunityId = $this->visits->record((string) $ref);

        return $this->reply($opportunityId !== null, $opportunityId, $slug, $attribute);
    }

    /**
     * Records a visit that used a check code. It never names a collaborator.
     *
     * @param string $slug The source slug.
     * @param string $attribute The order attribute the storefront writes the token to.
     * @param string $code The check code.
     * @param Request $request The request.
     * @return Response
     * @throws DatastoreErrorException When the visit could not be saved.
     */
    protected function check(string $slug, string $attribute, string $code, Request $request): Response
    {
        $origin = $request->getHeader('Origin');
        $opportunityId = $this->siteChecks?->recordVisit(
            $code,
            SiteCheck::VIA_STOREFRONT,
            $slug,
            is_string($origin) ? $origin : null
        );

        if ($opportunityId === null) {
            return $this->reply(false, null, $slug, $attribute);
        }

        return $this->response->setJson([
            'recorded' => true,
            'check' => true,
            'opportunityId' => $opportunityId,
            'visitToken' => $this->tokens->issue($slug, $opportunityId),
            'attribute' => $attribute,
            'attributionWindowDays' => SiteCheckService::TOKEN_DAYS,
        ])->setStatus(200);
    }

    /**
     * Queues the visit while the engine is paused, and settles the opportunity it will be recorded on.
     *
     * @param string $slug The source slug.
     * @param string $attribute The order attribute the storefront writes the token to.
     * @param string $ref The tracking code.
     * @param Request $request The request.
     * @return Response|null The response, or null when the queue did not take the visit.
     * @throws DatastoreErrorException When the code could not be looked up.
     */
    protected function queue(string $slug, string $attribute, string $ref, Request $request): ?Response
    {
        // A code that names no active collaborator is answered now, as it
        // would be live, and never queued.
        if ($this->visits->creditableCollaborator($ref) === null) {
            return $this->reply(false, null, $slug, $attribute);
        }

        return $this->unitOfWork->run(function () use ($slug, $attribute, $request): ?Response {
            // The guard left the locators only a signed visit token's
            // opportunity, so this is that one, or a new one.
            $opportunityId = $this->visitOpportunities->reserve(null);

            if ($this->pausedEvents->queue(PausedIngest::KIND_STOREFRONT_VISIT, $request, $opportunityId) === null) {
                return null;
            }

            return $this->response->setJson($this->withWindow([
                'recorded' => true,
                'queued' => true,
                'opportunityId' => $opportunityId,
                'visitToken' => $this->tokens->issue($slug, $opportunityId),
                'attribute' => $attribute,
            ]))->setStatus(202);
        }, fn(?Response $response) => $response !== null);
    }

    /**
     * Records a visit that was queued while the engine was paused, on the opportunity it was promised.
     *
     * @inheritDoc
     */
    public function replayPausedIngest(PausedIngest $event): void
    {
        $request = ReplayedRequest::fromPausedEvent($event);

        if ($this->attributeFor((string) $request->getParam('sourceSlug')) === null) {
            throw new PausedIngestRefusedException('The storefront this visit arrived on no longer takes visits.');
        }

        $this->visits->record((string) $request->getParam('ref'));
    }

    /**
     * @param string $slug The source slug.
     * @return string|null The order attribute the storefront writes the token to, or null when the source takes no visits.
     */
    protected function attributeFor(string $slug): ?string
    {
        $strategy = $this->sources->get($slug);

        return $strategy instanceof SupportsStorefrontVisits ? $strategy->getStorefrontAttribute() : null;
    }

    /**
     * @param bool $recorded Whether a visit was recorded.
     * @param int|null $opportunityId The opportunity it was recorded on.
     * @param string $slug The source slug.
     * @param string $attribute The order attribute the storefront writes the id to.
     * @return Response
     */
    protected function reply(bool $recorded, ?int $opportunityId, string $slug, string $attribute): Response
    {
        return $this->response->setJson($this->withWindow([
            'recorded' => $recorded,
            'opportunityId' => $opportunityId,
            'visitToken' => $opportunityId === null ? null : $this->tokens->issue($slug, $opportunityId),
            'attribute' => $attribute,
        ]))->setStatus(200);
    }

    /**
     * Adds how many days the snippet keeps the token, to an answer that hands one back.
     *
     * @param array<string, mixed> $reply
     * @return array<string, mixed>
     */
    protected function withWindow(array $reply): array
    {
        if ($this->attributionWindow !== null && ($reply['visitToken'] ?? null) !== null) {
            $reply['attributionWindowDays'] = $this->attributionWindow->days();
        }

        return $reply;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/storefront/{sourceSlug}/{storefrontKey}/visits';
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Post;
    }
}

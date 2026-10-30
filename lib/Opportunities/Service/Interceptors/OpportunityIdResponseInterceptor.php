<?php

namespace Siren\Opportunities\Service\Interceptors;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Opportunities\Core\Interfaces\CookieSetterStrategy;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Locators\OpportunityFromHeader;
use Siren\Opportunities\Core\Services\OpportunityTrackingTokenService;

/**
 * Adds the X-Siren-OID response header containing the opportunity ID.
 *
 * Resolves the opportunity ID using the following priority:
 * 1. Queued cookie (newly created opportunity from SiteVisit trigger)
 * 2. Request header (X-Siren-OID from incoming request)
 * 3. Browser cookie (existing opportunity from previous visit)
 *
 * Also ensures X-Siren-OID is included in Access-Control-Expose-Headers
 * so JavaScript clients can read the header in CORS contexts.
 *
 * Where the platform signs tracking values, which only Siren Cloud does, a
 * visit recorded in this request also gets X-Siren-Token: the same id with
 * Cloud's signature ({@see OpportunityTrackingTokenService}). A connected
 * site keeps that token and forwards it. Only the opportunity this request's
 * visit landed on is signed, never an id the caller sent in, so no request
 * can turn a guessed id into a token.
 *
 * @see \Siren\Opportunities\Core\Locators\OpportunityFromHeader
 * @see \Siren\Opportunities\Core\Locators\OpportunityFromCookie
 */
class OpportunityIdResponseInterceptor implements Interceptor
{
    protected const HEADER_NAME = 'X-Siren-OID';
    protected const TOKEN_HEADER_NAME = 'X-Siren-Token';
    protected const EXPOSE_HEADER = 'Access-Control-Expose-Headers';
    protected const COOKIE_NAME = 'oid';

    protected CookieSetterStrategy $cookieSetterStrategy;
    protected OpportunityFromHeader $opportunityFromHeader;
    protected OpportunityFromCookie $opportunityFromCookie;
    protected ?OpportunityTrackingTokenService $tokens;

    public function __construct(
        CookieSetterStrategy $cookieSetterStrategy,
        OpportunityFromHeader $opportunityFromHeader,
        OpportunityFromCookie $opportunityFromCookie,
        ?OpportunityTrackingTokenService $tokens = null
    ) {
        $this->cookieSetterStrategy = $cookieSetterStrategy;
        $this->opportunityFromHeader = $opportunityFromHeader;
        $this->opportunityFromCookie = $opportunityFromCookie;
        $this->tokens = $tokens;
    }

    /**
     * Adds the opportunity ID to the response headers.
     *
     * @param Request $request
     * @param Response $response
     * @return void
     */
    public function process(Request $request, Response $response): void
    {
        $visitOpportunityId = $this->visitOpportunityId();
        $opportunityId = $visitOpportunityId ?? $this->resolveOpportunityId();

        if ($opportunityId === null) {
            return;
        }

        $response->setHeader(self::HEADER_NAME, (string) $opportunityId);
        $this->ensureHeaderExposed($response, self::HEADER_NAME);

        $token = $visitOpportunityId !== null && $this->tokens !== null ? $this->tokens->issue($visitOpportunityId) : null;

        if ($token !== null) {
            $response->setHeader(self::TOKEN_HEADER_NAME, $token);
            $this->ensureHeaderExposed($response, self::TOKEN_HEADER_NAME);
        }
    }

    /**
     * The opportunity a visit recorded in this request landed on, from the
     * cookie the visit queued, or null when no visit was recorded.
     */
    protected function visitOpportunityId(): ?int
    {
        $queuedCookie = Arr::get($this->cookieSetterStrategy->getCookies(), self::COOKIE_NAME);

        if (is_array($queuedCookie)) {
            $queuedOid = Arr::get($queuedCookie, 'value');

            if (is_numeric($queuedOid)) {
                return (int) $queuedOid;
            }
        }

        return null;
    }

    /**
     * Resolves the opportunity ID using the priority order.
     *
     * @return int|null
     */
    protected function resolveOpportunityId(): ?int
    {
        // Priority 1, the queued cookie, is read by visitOpportunityId().
        // Priority 2: Request header
        $headerOid = $this->opportunityFromHeader->getOpportunityId();

        if ($headerOid !== null) {
            return $headerOid;
        }

        // Priority 3: Browser cookie
        return $this->opportunityFromCookie->getOpportunityId();
    }

    /**
     * Ensures a header is included in Access-Control-Expose-Headers.
     *
     * @param Response $response
     * @param string $header
     * @return void
     */
    protected function ensureHeaderExposed(Response $response, string $header): void
    {
        $existingExpose = $response->getHeader(self::EXPOSE_HEADER);

        if ($existingExpose === null || $existingExpose === '') {
            $response->setHeader(self::EXPOSE_HEADER, $header);
            return;
        }

        // Check if already included
        $exposedHeaders = array_map('trim', explode(',', $existingExpose));

        if (in_array($header, $exposedHeaders, true)) {
            return;
        }

        $response->setHeader(self::EXPOSE_HEADER, $existingExpose . ', ' . $header);
    }
}

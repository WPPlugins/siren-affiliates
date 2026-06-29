<?php

namespace Siren\Opportunities\Service\Interceptors;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Opportunities\Core\Interfaces\CookieSetterStrategy;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Locators\OpportunityFromHeader;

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
 * @see \Siren\Opportunities\Core\Locators\OpportunityFromHeader
 * @see \Siren\Opportunities\Core\Locators\OpportunityFromCookie
 */
class OpportunityIdResponseInterceptor implements Interceptor
{
    protected const HEADER_NAME = 'X-Siren-OID';
    protected const EXPOSE_HEADER = 'Access-Control-Expose-Headers';
    protected const COOKIE_NAME = 'oid';

    protected CookieSetterStrategy $cookieSetterStrategy;
    protected OpportunityFromHeader $opportunityFromHeader;
    protected OpportunityFromCookie $opportunityFromCookie;

    public function __construct(
        CookieSetterStrategy $cookieSetterStrategy,
        OpportunityFromHeader $opportunityFromHeader,
        OpportunityFromCookie $opportunityFromCookie
    ) {
        $this->cookieSetterStrategy = $cookieSetterStrategy;
        $this->opportunityFromHeader = $opportunityFromHeader;
        $this->opportunityFromCookie = $opportunityFromCookie;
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
        $opportunityId = $this->resolveOpportunityId();

        if ($opportunityId === null) {
            return;
        }

        $response->setHeader(self::HEADER_NAME, (string) $opportunityId);
        $this->ensureHeaderExposed($response);
    }

    /**
     * Resolves the opportunity ID using the priority order.
     *
     * @return int|null
     */
    protected function resolveOpportunityId(): ?int
    {
        // Priority 1: Queued cookie (newly created opportunity)
        $queuedCookies = $this->cookieSetterStrategy->getCookies();
        $queuedCookie = Arr::get($queuedCookies, self::COOKIE_NAME);

        if (is_array($queuedCookie)) {
            $queuedOid = Arr::get($queuedCookie, 'value');

            if (is_numeric($queuedOid)) {
                return (int) $queuedOid;
            }
        }

        // Priority 2: Request header
        $headerOid = $this->opportunityFromHeader->getOpportunityId();

        if ($headerOid !== null) {
            return $headerOid;
        }

        // Priority 3: Browser cookie
        return $this->opportunityFromCookie->getOpportunityId();
    }

    /**
     * Ensures X-Siren-OID is included in Access-Control-Expose-Headers.
     *
     * @param Response $response
     * @return void
     */
    protected function ensureHeaderExposed(Response $response): void
    {
        $existingExpose = $response->getHeader(self::EXPOSE_HEADER);

        if ($existingExpose === null || $existingExpose === '') {
            $response->setHeader(self::EXPOSE_HEADER, self::HEADER_NAME);
            return;
        }

        // Check if already included
        $exposedHeaders = array_map('trim', explode(',', $existingExpose));

        if (in_array(self::HEADER_NAME, $exposedHeaders, true)) {
            return;
        }

        $response->setHeader(self::EXPOSE_HEADER, $existingExpose . ', ' . self::HEADER_NAME);
    }
}

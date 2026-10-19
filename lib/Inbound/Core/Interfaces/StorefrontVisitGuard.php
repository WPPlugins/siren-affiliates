<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Platform middleware that admits a public storefront visit request.
 *
 * A hosted storefront (Shopify) records referral visits and order claims
 * from the shopper's browser, so those endpoints cannot ask for a secret:
 * POST /storefront/{sourceSlug}/{storefrontKey}/visits and .../orders. The storefront key in
 * the URL is public. It only names the org. A bound implementation must:
 *
 * 1. Limit how often one client address may call, before any lookup, so the
 *    key space cannot be probed and one browser cannot flood visits.
 * 2. Resolve the org that owns {storefrontKey} and set the tenant context,
 *    answering 404 for an unknown key.
 * 3. Limit how many visits one org's storefront may record per minute, so a
 *    flood against one store cannot use up its plan or crowd out other orgs.
 * 4. Make sure the visitor opportunity locators never see an opportunity id
 *    the caller chose. A raw `X-Siren-Oid` header or `oid` cookie on the
 *    request is discarded. The only existing opportunity a visit may add to
 *    is the one named by a `visitToken` that
 *    {@see \Siren\Inbound\Service\Services\StorefrontVisitTokenService}
 *    verifies for this org.
 *
 * Inbound is a SaaS domain, so the SaaS binds the only implementation
 * ({@see \Siren\SaaS\Auth\StorefrontVisitAuthMiddleware}).
 *
 * @see \Siren\Inbound\Service\Rest\RecordStorefrontVisit
 * @see \Siren\Inbound\Service\Rest\RecordStorefrontOrderClaim
 * @see \Siren\Inbound\Core\Interfaces\InboundRequestAuthMiddleware For the webhook seam.
 */
interface StorefrontVisitGuard extends Middleware
{
}

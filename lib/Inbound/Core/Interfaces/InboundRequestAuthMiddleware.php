<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Platform-specific middleware that authenticates an inbound webhook request.
 *
 * External platforms (Stripe, Shopify, ...) cannot send Siren API keys, so
 * inbound endpoints authenticate via a per-org random token embedded in the
 * URL: POST /inbound/{sourceSlug}/{token}. Each platform binds its own
 * implementation:
 *
 * - SaaS: resolves the org that owns the token and sets the tenant context,
 *   throwing a 404 for unknown tokens ({@see \Siren\SaaS\Auth\InboundTokenAuthMiddleware}).
 * - Single-tenant platforms: may bind a null implementation, since there is
 *   no tenant context to resolve.
 *
 * Runs before signature verification — it only establishes *which* org the
 * request belongs to; the source strategy proves authenticity afterwards.
 *
 * @see \Siren\Inbound\Service\Rest\ReceiveInboundWebhook
 * @see \Siren\Events\Core\Interfaces\EventIngestionAuthMiddleware For the analogous API-key seam.
 */
interface InboundRequestAuthMiddleware extends Middleware
{
}

<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Inbound\Core\Models\InboundWebhookResult;

/**
 * Contract for an inbound webhook source (Stripe, Shopify, Paddle, ...).
 *
 * An inbound source receives webhook payloads pushed by an external platform,
 * verifies they were genuinely sent by that platform, and maps them into
 * Siren domain events (SaleTriggered, RefundTriggered, ...).
 *
 * Implementations are registered in the InboundSourceRegistry via the
 * InboundSourceRegistryInitiated event, keyed by their slug. The slug is
 * also the URL segment for the receiving endpoint:
 * POST /inbound/{sourceSlug}/{token}.
 *
 * @see \Siren\Inbound\Core\Registries\InboundSourceRegistry
 * @see \Siren\Inbound\Core\Events\InboundSourceRegistryInitiated
 * @see \Siren\Inbound\Service\Rest\ReceiveInboundWebhook
 */
interface InboundSourceStrategy
{
    /**
     * Gets the unique slug identifying this source (e.g., 'stripe').
     *
     * Used as the registry key, the URL segment of the receiving endpoint,
     * and the config subtype under which the source's connection settings
     * (token, signing secret) are stored.
     *
     * @return string
     */
    public static function getSlug(): string;

    /**
     * Verifies that the request was genuinely signed by the external platform.
     *
     * Implementations must compare signatures in constant time and reject
     * stale timestamps where the platform's scheme includes one.
     *
     * @param Request $request The raw HTTP request (signature header + raw body).
     * @param string $signingSecret The per-org signing secret configured for this source.
     * @return bool True when the signature is valid.
     */
    public function verifySignature(Request $request, string $signingSecret): bool;

    /**
     * Maps a verified webhook payload into Siren domain events.
     *
     * Unknown or irrelevant payloads must be mapped to an ignored result —
     * never an exception — because most platforms retry deliveries on
     * non-2xx responses.
     *
     * Called with tenant context already resolved, so implementations may
     * safely read and write tenant-scoped datastores (e.g., entity mappings).
     *
     * @param Request $request The verified HTTP request.
     * @return InboundWebhookResult The domain events to broadcast, or an ignored result.
     */
    public function mapToEvents(Request $request): InboundWebhookResult;
}

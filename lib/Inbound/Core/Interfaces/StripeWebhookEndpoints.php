<?php

namespace Siren\Inbound\Core\Interfaces;

/**
 * The webhook endpoints of the Stripe account whose key Siren holds.
 */
interface StripeWebhookEndpoints
{
    /**
     * Every endpoint the account has, or null when Siren holds no key, or
     * the key cannot list endpoints.
     *
     * @return list<array{url: string, status: string, livemode: bool}>|null
     */
    public function list(): ?array;
}

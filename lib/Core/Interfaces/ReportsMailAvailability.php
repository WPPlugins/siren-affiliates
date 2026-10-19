<?php

namespace Siren\Core\Interfaces;

/**
 * A mail transport that can say, before anything is sent, whether it is set
 * up to send at all.
 *
 * A caller that must answer the same way for every address, such as a
 * password reset request, asks this first. It can then refuse every request
 * alike when no email can go out, where finding out at send time would only
 * be known for the addresses that have an account.
 */
interface ReportsMailAvailability
{
    public function isConfigured(): bool;
}

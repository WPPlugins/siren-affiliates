<?php

namespace Siren\Http\Core\Interfaces;

use Siren\Http\Core\Exceptions\UnsafeUrlException;
use Siren\Http\Core\Models\OutboundResult;

/**
 * Sends a request to a URL a customer controls.
 *
 * Use this, never the platform fetch strategy, whenever the destination comes
 * from customer input. The fetch strategy talks to services the operator
 * configured, many of them on private addresses, so it cannot apply the
 * network rules this client enforces on every call.
 */
interface OutboundHttpClient
{
    /**
     * @param string $url The customer's URL.
     * @param string $body The request body, sent as is.
     * @param array<string, string> $headers Header name to value.
     * @return OutboundResult What came back, or the transport error.
     * @throws UnsafeUrlException When the URL or the address it resolves to is not allowed. Nothing was sent.
     */
    public function post(string $url, string $body, array $headers = []): OutboundResult;
}

<?php

namespace Siren\Recipes\Core\Traits;

use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

/**
 * Reads the reason a fetch failed from the response a FetchStrategy returned.
 *
 * A fetch strategy reports a request that never reached the remote server
 * (DNS failure, refused connection, timeout) as a response whose error message
 * holds the transport error. Reporting that as "returned HTTP 500" names a
 * server reply that never happened, so callers ask for the reason first and
 * fall back to the status only when there is none.
 */
trait CanDescribeFetchFailure
{
    /**
     * @param Response $response A response with a non-2xx status.
     * @return string|null The error the response carries, or null when it only has a status.
     */
    protected function describeFetchFailure(Response $response): ?string
    {
        try {
            $reason = $response->getErrorMessage();
        } catch (\Throwable $e) {
            // A remote error body that is not a plain string. The status is all we have.
            return null;
        }

        return $reason !== null && $reason !== '' ? $reason : null;
    }
}

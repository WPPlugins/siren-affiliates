<?php

namespace Siren\Utilities\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Utilities\Service\Services\RepairActionService;

/**
 * Refuses, with 403, a known repair this platform does not let the caller run.
 *
 * Runs after {@see RequireKnownRepairMiddleware}, so an unknown id is still a
 * 404. On Siren Cloud a repair that acts beyond the caller's org is refused
 * here before any job is queued.
 *
 * @see \Siren\Utilities\Core\Interfaces\UtilitiesExposurePolicy::allowsRepair()
 */
class RequireAllowedRepairMiddleware implements Middleware
{
    public function __construct(
        protected RepairActionService $repairs,
    ) {
    }

    public function process(Request $request): void
    {
        $id = (string) $request->getParam('id');

        if ($this->repairs->isAllowed($id)) {
            return;
        }

        throw new RestException(
            'This repair works on the whole platform, so it cannot be run from your account.',
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
            ['id' => $id], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            403
        );
    }
}

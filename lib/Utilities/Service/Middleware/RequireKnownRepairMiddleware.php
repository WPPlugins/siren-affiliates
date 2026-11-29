<?php

namespace Siren\Utilities\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Utilities\Service\Services\RepairActionService;

/**
 * Answers 404 when the repair id in the URL is not a registered repair.
 *
 * The id names a resource, so an unknown one is "not found". Without this the
 * controller queued a job for any id that matched the route pattern and
 * answered 202, and the job then failed in the worker.
 *
 * Runs after the auth middleware, so a caller who may not run repairs learns
 * nothing about which ids exist.
 *
 * @see \Siren\Utilities\Service\Rest\RunRepair
 */
class RequireKnownRepairMiddleware implements Middleware
{
    public function __construct(
        protected RepairActionService $repairs,
    ) {
    }

    public function process(Request $request): void
    {
        $id = (string) $request->getParam('id');

        if ($id !== '' && $this->repairs->find($id) !== null) {
            return;
        }

        throw new RestException(
            \esc_html(sprintf('Unknown repair action: %s', $id)),
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
            ['id' => $id], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            404
        );
    }
}

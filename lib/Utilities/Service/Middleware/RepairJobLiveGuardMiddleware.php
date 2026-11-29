<?php

namespace Siren\Utilities\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Utilities\Service\Executors\RepairJobExecutor;
use Siren\Utilities\Service\Services\RepairActionService;
use Siren\Jobs\Service\Services\JobService;

/**
 * Blocks a repair dispatch when the same repair id already has a
 * queued or running job for the current tenant. Short-circuits with
 * a 409 before the controller runs so RunRepair can stay a
 * single-line dispatch.
 *
 * The message carries the repair's human label — resolved from
 * {@see RepairActionService} rather than hardcoded — so the UI's
 * "already running" toast reads naturally regardless of which repair
 * tripped the guard.
 */
class RepairJobLiveGuardMiddleware implements Middleware
{
    public function __construct(
        protected JobService $jobs,
        protected RepairActionService $repairs,
    ) {
    }

    public function process(Request $request): void
    {
        $id = (string) $request->getParam('id');
        if ($id === '') {
            return;
        }

        if (!$this->jobs->hasLiveJobOfType(RepairJobExecutor::TYPE, $id)) {
            return;
        }

        $action = $this->repairs->find($id);
        $label = $action === null ? $id : $action->getLabel();

        throw new RestException(
            \esc_html(sprintf('Repair "%s" is already running.', $label)),
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
            ['id' => $id], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            409
        );
    }
}

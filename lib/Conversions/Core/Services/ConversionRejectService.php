<?php

namespace Siren\Conversions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Conversions\Core\Models\Conversion;

/**
 * Mirror of {@see ConversionApproveService}: marks conversions as `rejected` and broadcasts
 * the {@see ConversionRejected} event so listeners (notably {@see \Siren\Incentives\Engine\Core\Handlers\RejectObligations})
 * can transition the obligation chain. Centralizing this keeps every reject-path —
 * `POST /conversions/bulk action=reject`, the unbind-cascade interceptor, refund handling —
 * going through one code path instead of duplicating the update + broadcast pair across
 * call sites.
 */
class ConversionRejectService
{
    protected ConversionDatastore $conversions;
    protected EventStrategy $event;
    protected LoggerStrategy $logger;

    public function __construct(ConversionDatastore $conversions, EventStrategy $event, LoggerStrategy $logger)
    {
        $this->conversions = $conversions;
        $this->event = $event;
        $this->logger = $logger;
    }

    /**
     * Rejects each conversion: status -> 'rejected', then broadcast {@see ConversionRejected}.
     * Re-fetches each model after the update so subscribers see the post-update state.
     *
     * Errors on individual records are logged and skipped — the caller's intent ("reject this
     * batch") is best honored by processing the rest rather than aborting halfway.
     *
     * @return int Number of conversions whose status update + ConversionRejected broadcast both
     *             succeeded. Callers can trust this for partial-success reporting; records
     *             skipped due to RecordNotFoundException or logged DatastoreErrorException are
     *             not counted.
     */
    public function rejectConversions(Conversion ...$conversions): int
    {
        $broadcast = 0;
        foreach ($conversions as $conversion) {
            try {
                $this->conversions->update($conversion->getId(), ['status' => 'rejected']);
                /** @var Conversion $refreshed */
                $refreshed = $this->conversions->find($conversion->getId());
                $this->event->broadcast(new ConversionRejected($refreshed));
                $broadcast++;
            } catch (RecordNotFoundException $e) {
                // Race: deleted between fetch and update — skip silently.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
        return $broadcast;
    }
}

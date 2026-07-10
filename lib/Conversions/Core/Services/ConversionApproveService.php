<?php

namespace Siren\Conversions\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Conversions\Core\Models\Conversion;

/**
 * Updates a batch of conversions to `complete` and broadcasts {@see ConversionApproved} per
 * record so listeners (notably {@see \Siren\Incentives\Core\Listeners\MarkObligationsAsPending})
 * transition the obligation chain.
 *
 * Differs from {@see ConversionRejectService} on error semantics: this service aborts the
 * batch on the first datastore error (the inner `setStatus` loop has no per-record try/catch),
 * while reject is per-record resilient. The two actions fronted by `ConversionBulkAction`
 * (`approve` and `reject` on `POST /conversions/bulk`) inherit that asymmetry today — approve
 * is "all or nothing," reject is "process what you can." Worth aligning on the next pass; not
 * changed here to avoid behavior drift on the approve path that's been shipped for releases.
 */
class ConversionApproveService
{
    protected ConversionDatastore $conversions;
    protected EventStrategy $event;

    public function __construct(ConversionDatastore $conversions, EventStrategy $event)
    {
        $this->event = $event;
        $this->conversions = $conversions;
    }

    protected function setStatus(array $ids, string $status)
    {
        foreach ($ids as $id) {
            $this->conversions->update($id, ['status' => $status]);
        }
    }

    /**
     * Approves multiple conversions by marking them as complete and broadcasting approval events.
     *
     * @param Conversion ...$conversions The conversion models to approve.
     * @return void
     * @see ConversionApproved
     */
    public function approveConversions(Conversion ...$conversions)
    {
        $ids = Arr::pluck($conversions, 'id');
        $this->setStatus($ids, 'complete');

        foreach($conversions as $model) {
            /** @var Conversion $model */
            $model = $this->conversions->find($model->getId());
            $this->event->broadcast(new ConversionApproved($model));
        }
    }
}
<?php

namespace Siren\Conversions\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Conversions\Core\Models\Conversion;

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
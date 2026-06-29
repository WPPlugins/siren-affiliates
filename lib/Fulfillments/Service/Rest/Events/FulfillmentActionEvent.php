<?php

namespace Siren\Fulfillments\Service\Rest\Events;

use Siren\Core\Service\Events\ModelRestActionEvent;
use Siren\Fulfillments\Core\Models\Fulfillment;

/**
 * Event dispatched when a REST action is performed on a Fulfillment.
 *
 * @see \Siren\Core\Service\Events\ModelRestActionEvent
 * @see \Siren\Fulfillments\Core\Models\Fulfillment
 */
class FulfillmentActionEvent extends ModelRestActionEvent
{
    /**
     * Returns the model class this event is associated with.
     *
     * @return string The fully qualified class name of the Fulfillment model
     */
    protected function getModelClass(): string
    {
        return Fulfillment::class;
    }
}

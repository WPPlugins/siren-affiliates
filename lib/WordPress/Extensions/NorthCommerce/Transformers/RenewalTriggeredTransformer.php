<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use Siren\Commerce\Events\RenewalTriggered;

class RenewalTriggeredTransformer
{
    public function getTransactionCompletedEvent(): ?RenewalTriggered
    {
        //TODO: SEE Integration class for related task.
        return null;
    }
}
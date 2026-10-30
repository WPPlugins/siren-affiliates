<?php

namespace Siren\Fulfillments\Core\Interfaces;

use Siren\Fulfillments\Core\Models\Fulfillment;

interface FulfillmentGenerationService
{
    /**
     * Generate fulfillments and payouts for approved obligations.
     *
     * @param int[]|null $obligationIds Optional list of obligation IDs to include.
     * @return Fulfillment[]
     */
    public function generate(?array $obligationIds = null): array;
}

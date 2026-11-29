<?php

namespace Siren\Fulfillments\Core\Interfaces;

use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\PayoutActor;
use Siren\Obligations\Core\Models\Obligation;

interface FulfillmentGenerationService
{
    /**
     * Generate fulfillments and payouts for approved obligations.
     *
     * @param int[]|null $obligationIds Optional list of obligation IDs to include.
     * @param PayoutActor|null $actor The member who asked for it by hand. Null for an automatic run.
     * @return Fulfillment[]
     */
    public function generate(?array $obligationIds = null, ?PayoutActor $actor = null): array;

    /**
     * The approved rewards the last {@see generate()} on this instance left
     * out because their collaborator may not be paid now. They stay approved.
     *
     * @return list<Obligation>
     */
    public function leftOut(): array;
}

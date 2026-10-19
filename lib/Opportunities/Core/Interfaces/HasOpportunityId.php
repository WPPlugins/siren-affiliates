<?php

namespace Siren\Opportunities\Core\Interfaces;

/**
 * Exposes the existing Siren opportunity associated with an event or model.
 *
 * The opportunity ID identifies the Siren opportunity, not an external
 * provider entity.
 */
interface HasOpportunityId
{
    /**
     * Returns the ID of the associated Siren opportunity.
     *
     * @return int The Siren opportunity ID.
     */
    public function getOpportunityId(): int;
}

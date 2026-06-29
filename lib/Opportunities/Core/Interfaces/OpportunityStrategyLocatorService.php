<?php

namespace Siren\Opportunities\Core\Interfaces;

interface OpportunityStrategyLocatorService
{
    /**
     * @return OpportunityTriggerStrategy[]
     */
    public function getActive(): array;
}
<?php

namespace Siren\Opportunities\Core\Interfaces;

use Siren\Opportunities\Core\Models\Opportunity;

interface OpportunityLocatorService
{
    /**
     * Locates the specified opportunity using the specified list of locators.
     *
     * @param array{locator: string, transformer: callable}|string ...$locators
     * @return Opportunity|null
     */
    public function locateUsing(...$locators): ?Opportunity;
}
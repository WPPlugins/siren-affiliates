<?php

namespace Siren\Opportunities\Core\Interfaces;

interface OpportunityLocator
{
    /**
     * Attempts to locate and return the opportunity ID from the source managed by this locator.
     *
     * @return int|null The opportunity ID if found, null otherwise.
     */
    public function getOpportunityId(): ?int;

    /**
     * Returns the unique identifier for this opportunity locator type.
     *
     * @return string The unique identifier string for this locator implementation.
     */
    public static function getId(): string;
}
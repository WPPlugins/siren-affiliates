<?php

namespace Siren\Utilities\Service\Factories;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Models\UtilitiesInfo;
use Siren\Utilities\Core\Models\UtilitiesInfoSection;

/**
 * Produces a {@see UtilitiesInfo} payload from every registered
 * {@see \Siren\Utilities\Core\Interfaces\UtilitiesInfoContributor}.
 *
 * Broadcasts {@see UtilitiesInfoRequested} so platform / tier initializers can
 * append their own contributors; the returned envelope is JSON-friendly and
 * safe to surface in the admin UI verbatim.
 */
class UtilitiesInfoFactory
{
    public function __construct(
        protected EventStrategy $events,
    ) {
    }

    public function make(): UtilitiesInfo
    {
        $event = new UtilitiesInfoRequested();
        $this->events->broadcast($event);

        $sections = [];
        foreach ($event->getContributors() as $contributor) {
            $sections[] = new UtilitiesInfoSection(
                $contributor->getKey(),
                $contributor->getLabel(),
                $contributor->getRows(),
            );
        }

        return new UtilitiesInfo(gmdate('c'), $sections);
    }
}

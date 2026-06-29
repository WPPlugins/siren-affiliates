<?php

namespace Siren\Utilities\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Core\Models\StatusReport;
use Siren\Utilities\Core\Models\StatusSection;

/**
 * Builds the envelope returned by GET /utilities/status.
 *
 * Broadcasts {@see StatusReportRequested} so every tier + platform can hook
 * its own {@see \Siren\Utilities\Core\Interfaces\StatusContributor}. The output
 * shape mirrors the WooCommerce Status pattern. Each section is a card
 * title + rows the UI can render with status chips.
 */
class StatusReportService
{
    public function __construct(
        protected EventStrategy $events,
    ) {
    }

    public function collect(): StatusReport
    {
        $event = new StatusReportRequested();
        $this->events->broadcast($event);

        $sections = [];
        foreach ($event->getContributors() as $contributor) {
            $sections[] = new StatusSection(
                $contributor->getKey(),
                $contributor->getLabel(),
                $contributor->getRows(),
            );
        }

        return new StatusReport(gmdate('c'), $sections);
    }
}

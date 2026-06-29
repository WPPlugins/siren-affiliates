<?php

namespace Siren\Utilities\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Interfaces\StatusContributor;

/**
 * Mutable event fired at the start of a /utilities/status request.
 *
 * Listeners call {@see addContributor} to register a status section. The
 * {@see \Siren\Utilities\Service\Services\StatusReportService} then collects
 * all contributors and emits their rows in registration order.
 */
final class StatusReportRequested implements Event
{
    /** @var list<StatusContributor> */
    protected array $contributors = [];

    public function addContributor(StatusContributor $contributor): void
    {
        $this->contributors[] = $contributor;
    }

    /**
     * @return list<StatusContributor>
     */
    public function getContributors(): array
    {
        return $this->contributors;
    }

    public static function getId(): string
    {
        return 'status_report_requested';
    }
}

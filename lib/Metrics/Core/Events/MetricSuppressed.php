<?php

namespace Siren\Metrics\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Models\Distributor;

/**
 * Broadcast after a proposed metric was vetoed (see {@see MetricCreationProposed}) — the
 * "didn't happen" sibling of {@see MetricsTriggered}. Carries the tuple plus the suppression
 * reason key so downstream listeners can react (today: the Plus listener that records the
 * suppression as an activity-feed note).
 *
 * Distributor-side twin of {@see \Siren\Engagements\Core\Events\EngagementSuppressed}.
 */
class MetricSuppressed implements Event
{
    public function __construct(
        protected Distributor $distributor,
        protected Collaborator $collaborator,
        protected string $metricType,
        protected ?int $opportunityId,
        protected ?string $reason
    ) {
    }

    public function getDistributor(): Distributor
    {
        return $this->distributor;
    }

    public function getCollaborator(): Collaborator
    {
        return $this->collaborator;
    }

    public function getMetricType(): string
    {
        return $this->metricType;
    }

    public function getOpportunityId(): ?int
    {
        return $this->opportunityId;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public static function getId(): string
    {
        return 'metric_suppressed';
    }
}

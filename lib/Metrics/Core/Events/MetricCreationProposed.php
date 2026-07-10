<?php

namespace Siren\Metrics\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Models\Distributor;

/**
 * Broadcast at the metric-creation choke point ({@see \Siren\Metrics\Core\Services\MetricTriggerService})
 * BEFORE a metric is persisted, so any listener may veto it.
 *
 * Generic, tier-agnostic extensibility hook — Core knows nothing about *why* a metric might be
 * suppressed. The Plus "customer filters" feature is the only listener today; on builds without
 * it the event is broadcast and ignored. The opportunity id is optional (metrics aren't
 * intrinsically opportunity-scoped; only opportunity-bearing triggers carry one).
 *
 * The veto state lives on the event itself (a listener calls {@see suppress()} with a stable
 * reason key); the trigger service reads {@see isSuppressed()} / {@see getReason()} afterwards.
 * Distributor-side twin of {@see \Siren\Engagements\Core\Events\EngagementCreationProposed}.
 */
class MetricCreationProposed implements Event
{
    private bool $suppressed = false;
    private ?string $reason = null;

    public function __construct(
        protected Distributor $distributor,
        protected Collaborator $collaborator,
        protected string $metricType,
        protected ?int $opportunityId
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

    /**
     * Veto this metric's creation. $reason is a stable key (also a note-blueprint id) that
     * travels with the suppression so it can be logged and recorded in the activity feed.
     */
    public function suppress(string $reason): void
    {
        $this->suppressed = true;
        $this->reason = $reason;
    }

    public function isSuppressed(): bool
    {
        return $this->suppressed;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public static function getId(): string
    {
        return 'metric_creation_proposed';
    }
}

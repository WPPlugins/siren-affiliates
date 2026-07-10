<?php

namespace Siren\Metrics\Core\Services;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore;
use Siren\Distributions\Core\Exceptions\DistributionScheduleFailed;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Distributions\Core\Services\DistributionLocatorService;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastore;
use Siren\Metrics\Core\Events\MetricCreationProposed;
use Siren\Metrics\Core\Interfaces\MetricCalculationStrategyProviderService;
use Siren\Metrics\Core\Models\Metric;
use Siren\Metrics\Core\Models\MetricCalculationContext;
use Siren\Metrics\Core\Models\MetricCalculationResult;
use Siren\Metrics\Core\Events\MetricSuppressed;

/**
 * Creates metrics for a (distributor, metric type, triggering
 * collaborator) tuple. The calculation strategy registered on the
 * distributor × metric-type row decides who gets metric credits and at
 * what scores; the service loops the calc results and persists one row
 * each against the distributor's current distribution period.
 */
class MetricTriggerService
{
    protected DateFormatterService $dateFormatter;
    protected LoggerStrategy $logger;
    protected MetricDatastore $metrics;
    protected DistributorMetricTypeDatastore $distributorMetricTypes;
    protected DistributionDatastore $distributions;
    protected DistributionLocatorService $distributionLocator;
    protected MetricCalculationStrategyProviderService $calculations;
    protected CollaboratorDatastore $collaborators;
    protected EventStrategy $events;

    public function __construct(
        DistributionLocatorService                $distributionLocator,
        DistributionDatastore                     $distributionDatastore,
        DistributorMetricTypeDatastore            $distributorMetricTypes,
        MetricDatastore                           $metrics,
        DateFormatterService                      $dateFormatter,
        LoggerStrategy                            $logger,
        MetricCalculationStrategyProviderService  $calculations,
        CollaboratorDatastore                     $collaborators,
        EventStrategy                             $events
    ) {
        $this->distributionLocator = $distributionLocator;
        $this->distributions = $distributionDatastore;
        $this->distributorMetricTypes = $distributorMetricTypes;
        $this->logger = $logger;
        $this->metrics = $metrics;
        $this->dateFormatter = $dateFormatter;
        $this->calculations = $calculations;
        $this->collaborators = $collaborators;
        $this->events = $events;
    }

    /**
     * Backward-compatible single-metric entry point. Custom metric trigger
     * strategies in third-party plugins still call this. Internally
     * delegates to {@see triggerMetrics()} and returns the first emitted
     * Metric (or null) — matches the pre-refactor contract for `fixed`.
     *
     * Cascade calcs that produce multiple results will only surface their
     * first to callers that use this method; cascade-aware callers should
     * use `triggerMetrics()` directly.
     *
     * @deprecated since 1.3.0 — use {@see triggerMetrics()} which returns
     *             the full Metric[] for calcs that produce more than one
     *             row. This wrapper exists so existing third-party metric
     *             trigger strategies don't fatal on upgrade and will be
     *             removed in a future major version.
     *
     * @param ?int $opportunityId The opportunity in play when the triggering event carries one
     *                            (null otherwise); threaded to the customer filters so an
     *                            attribution-based filter can suppress the metric.
     */
    public function triggerMetric(
        Distributor $distributor,
        Collaborator $collaborator,
        string $metricType,
        ?int $opportunityId = null
    ): ?Metric {
        $metrics = $this->triggerMetrics($distributor, $collaborator, $metricType, $opportunityId);
        return $metrics[0] ?? null;
    }

    /**
     * Resolves the distributor's calc strategy for this metric type, runs
     * it, and creates one Metric row per result against the distributor's
     * current distribution period. Returns the array of Metric records
     * created or updated.
     *
     * @param ?int $opportunityId The opportunity in play when the triggering event carries one
     *                            (null otherwise); threaded to the customer filters so an
     *                            attribution-based filter can suppress the metric.
     * @return Metric[]
     */
    public function triggerMetrics(
        Distributor  $distributor,
        Collaborator $triggeringCollaborator,
        string       $metricType,
        ?int         $opportunityId = null
    ): array {
        if (!$this->canTrigger($distributor, $triggeringCollaborator)) {
            return [];
        }

        // Generic veto hook: broadcast before persisting so any listener may suppress this
        // metric. Core knows nothing about why — the Plus "customer filters" feature is the only
        // listener today. The opportunity id is optional — only present when the triggering
        // metric strategy fired on an opportunity-bearing event.
        $proposal = new MetricCreationProposed($distributor, $triggeringCollaborator, $metricType, $opportunityId);
        $this->events->broadcast($proposal);
        if ($proposal->isSuppressed()) {
            $this->logger->info('Metric creation suppressed by a customer filter.', [
                'reason' => $proposal->getReason(),
                'distributorId' => $distributor->getId(),
                'collaboratorId' => $triggeringCollaborator->getId(),
                'opportunityId' => $opportunityId,
                'metricType' => $metricType,
            ]);
            $this->events->broadcast(new MetricSuppressed(
                $distributor,
                $triggeringCollaborator,
                $metricType,
                $opportunityId,
                $proposal->getReason()
            ));
            return [];
        }

        try {
            $dmType = $this->distributorMetricTypes->getMetricTypeForDistributor(
                $distributor->getId(),
                $metricType
            );
        } catch (RecordNotFoundException $e) {
            // Distributor isn't configured for this metric type — silent skip.
            return [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        $calc = $this->calculations->get($dmType->getCalculationType());
        if ($calc === null) {
            $this->logger->logException(new \RuntimeException(sprintf(
                "DistributorMetricType %d references unregistered calculation '%s'.",
                $dmType->getId(),
                $dmType->getCalculationType()
            )));
            return [];
        }

        try {
            $distribution = $this->distributionLocator->getOrCreateCurrentDistribution($distributor);
        } catch (DistributionScheduleFailed $e) {
            $this->logger->logException($e);
            return [];
        }

        $context = new MetricCalculationContext(
            $distributor,
            $triggeringCollaborator,
            $metricType,
            $dmType->getId()
        );

        $metrics = [];
        foreach ($calc->calculate($context) as $result) {
            /** @var MetricCalculationResult $result */
            $metric = $this->upsertMetric($distribution, $result->collaboratorId, $result->score);
            if ($metric !== null) {
                $metrics[] = $metric;
            }
        }

        return $metrics;
    }

    protected function canTrigger(Distributor $distributor, Collaborator $collaborator): bool
    {
        return $distributor->getStatus() === 'active'
            && $collaborator->getStatus() === 'active';
    }

    /**
     * Creates or updates the metric row for (collaborator, distribution).
     * New rows take the result's score; existing rows have the score
     * ADDED to their current value (preserves the pre-refactor
     * accumulator semantics).
     */
    private function upsertMetric(Distribution $distribution, int $collaboratorId, int $score): ?Metric
    {
        $existing = $this->getActiveMetric($collaboratorId, $distribution->getId());

        try {
            if (!$existing) {
                return $this->metrics->create([
                    'collaboratorId' => $collaboratorId,
                    'distributionId' => $distribution->getId(),
                    'score' => $score,
                ]);
            }

            $this->metrics->update($existing->getId(), [
                'score' => $existing->getScore() + $score,
                'dateModified' => $this->dateFormatter->getDateStringOrNull(new \DateTime()),
            ]);

            /** @var Metric $updated */
            $updated = $this->metrics->find($existing->getId());
            return $updated;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }

    private function getActiveMetric(int $collaboratorId, int $distributionId): ?Metric
    {
        try {
            return $this->metrics->getActiveMetric($collaboratorId, $distributionId);
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }
}

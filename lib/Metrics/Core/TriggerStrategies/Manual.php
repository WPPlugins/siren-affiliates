<?php

namespace Siren\Metrics\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Metrics\Core\Events\ManualMetricRequested;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Metrics\Core\Models\Metric;
use Siren\Metrics\Core\Services\CollaboratorActiveDistributorService;
use Siren\Metrics\Core\Services\MetricTriggerService;
use Siren\Translations\Core\Services\TranslationService;

/**
 * Metric trigger strategy for manual metric attribution.
 *
 * This strategy creates or updates metrics when a ManualMetricRequested event is broadcast.
 * It finds all active distributors with 'manual' metric type configured for the collaborator
 * and triggers a metric for each one.
 *
 * @see \Siren\Metrics\Core\Events\ManualMetricRequested
 * @see \Siren\Metrics\Core\Services\ManualMetricAttributionService
 */
class Manual implements MetricTriggerStrategy
{
    protected CollaboratorActiveDistributorService $activeDistributorService;
    protected MetricTriggerService $metricTriggerService;
    protected TranslationService $translator;

    /**
     * @param MetricTriggerService $metricTriggerService Service to create/update metrics.
     * @param CollaboratorActiveDistributorService $activeDistributorService Service to find active distributors.
     * @param TranslationService $translator Translation service.
     */
    public function __construct(
        MetricTriggerService                 $metricTriggerService,
        CollaboratorActiveDistributorService $activeDistributorService,
        TranslationService                   $translator
    ) {
        $this->metricTriggerService = $metricTriggerService;
        $this->activeDistributorService = $activeDistributorService;
        $this->translator = $translator;
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return $this->translator->translate('Manual');
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return $this->translator->translate('Triggers a metric when manually attributed via API or admin action.');
    }

    /**
     * @inheritDoc
     */
    public function getTriggeringEvents(): array
    {
        return [ManualMetricRequested::class];
    }

    /**
     * @inheritDoc
     */
    public function maybeCreateOrUpdateMetrics(Event $event): array
    {
        if (!$event instanceof ManualMetricRequested) {
            return [];
        }

        $collaborator = $event->getCollaborator();
        $distributors = $this->activeDistributorService->getActiveDistributorIds($this->getId(), $collaborator->getId());

        // Each distributor runs its calc and returns N metrics (one per
        // result). Cascade calcs may produce many; Fixed produces one.
        $result = [];
        foreach ($distributors as $distributor) {
            /** @var Distributor $distributor */
            $result = array_merge(
                $result,
                $this->metricTriggerService->triggerMetrics(
                    $distributor, $collaborator, $this->getId()
                )
            );
        }
        return $result;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'manual';
    }
}

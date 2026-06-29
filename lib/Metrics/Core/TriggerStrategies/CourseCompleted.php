<?php

namespace Siren\Metrics\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Engagements\Core\Locators\CollaboratorFromMappingTable;
use Siren\Metrics\Core\Models\Metric;
use Siren\Metrics\Core\Services\CollaboratorActiveDistributorService;
use Siren\Metrics\Core\Services\MetricTriggerService;
use Siren\LMS\Core\Events\StudentCompletedCourse;
use Siren\LMS\Core\Models\Educator;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Locators\OpportunityFromMappingTable;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Translations\Core\Services\TranslationService;

class CourseCompleted implements MetricTriggerStrategy
{
    protected CollaboratorFromMappingTable $collaboratorFromMappingTable;
    protected CollaboratorLocatorService $collaboratorLocatorService;
    protected CollaboratorActiveDistributorService $activeDistributorService;
    protected MetricTriggerService $metricTriggerService;
    protected OpportunityLocatorService $opportunityLocatorService;
    protected TranslationService $translator;

    public function __construct(
        CollaboratorFromMappingTable $collaboratorFromMappingTable,
        CollaboratorLocatorService $collaboratorLocatorService,
        MetricTriggerService         $metricTriggerService,
        OpportunityLocatorService $opportunityLocatorService,
        CollaboratorActiveDistributorService $activeDistributorService,
        TranslationService $translator
    )
    {
        $this->opportunityLocatorService = $opportunityLocatorService;
        $this->metricTriggerService = $metricTriggerService;
        $this->activeDistributorService = $activeDistributorService;
        $this->collaboratorLocatorService = $collaboratorLocatorService;
        $this->collaboratorFromMappingTable = $collaboratorFromMappingTable;
        $this->translator = $translator;
    }

    public function getName(): string
    {
        return $this->translator->translate('Course Completed');
    }

    public function getDescription(): string
    {
        return $this->translator->translate('Triggers a metric for the course creator when a student completes their course.');
    }

    public function getTriggeringEvents(): array
    {
        return [StudentCompletedCourse::class];
    }

    protected function getEducatorCollaborator(Educator $educator): ?Collaborator
    {
        return $this->collaboratorLocatorService->locateUsing(
            $this->collaboratorFromMappingTable->setExternalId($educator->getId())->setExternalType('user')
        );
    }

    /**
     * @param Collaborator $collaborator
     * @return Metric[]
     */
    protected function createOrUpdateMetrics(Collaborator $collaborator): array
    {
        $distributors = $this->activeDistributorService->getActiveDistributorIds($this->getId(), $collaborator->getId());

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

    public function maybeCreateOrUpdateMetrics(Event $event): array
    {
        if (!$event instanceof StudentCompletedCourse) {
            return [];
        }

        $educators = $event->getEducators();
        $result = [];
        foreach($educators as $educator) {
            $collaborator = $this->getEducatorCollaborator($educator);

            if ($collaborator) {
                $result = Arr::merge($result, $this->createOrUpdateMetrics($collaborator));
            }
        }

        return $result;
    }

    /** @inheritDoc */
    public static function getId(): string
    {
        return 'courseCompleted';
    }
}
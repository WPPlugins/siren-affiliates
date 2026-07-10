<?php

namespace Siren\Metrics\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService;
use Siren\Collaborators\Core\Locators\CollaboratorFromRequest;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Engagements\Core\Locators\CollaboratorFromUrl;
use Siren\Metrics\Core\Services\CollaboratorActiveDistributorService;
use Siren\Metrics\Core\Services\MetricTriggerService;
use Siren\Opportunities\Core\Events\OpportunityTriggered;
use Siren\Translations\Core\Services\TranslationService;

class ReferredSiteVisit implements MetricTriggerStrategy
{
    protected CollaboratorLocatorService $collaboratorLocatorService;
    protected TranslationService $translator;
    protected CollaboratorActiveDistributorService $activeDistributorService;
    protected MetricTriggerService $metricTriggerService;
    protected CollaboratorFromUrl $collaboratorFromUrl;
    protected CollaboratorFromRequest $collaboratorFromRequest;

    public function __construct(
        CollaboratorFromUrl              $collaboratorFromUrl,
        CollaboratorFromRequest          $collaboratorFromRequest,
        CollaboratorLocatorService       $locatorService,
        MetricTriggerService             $metricTriggerService,
        TranslationService               $translator,
        CollaboratorActiveDistributorService $activeDistributorService
    )
    {
        $this->collaboratorFromUrl = $collaboratorFromUrl;
        $this->collaboratorFromRequest = $collaboratorFromRequest;
        $this->metricTriggerService = $metricTriggerService;
        $this->activeDistributorService = $activeDistributorService;
        $this->collaboratorLocatorService = $locatorService;
        $this->translator = $translator;
    }

    /** @inheritDoc */
    public function getName(): string
    {
        return $this->translator->translate('Site Visited');
    }

    /** @inheritDoc */
    public function getDescription(): string
    {
        return $this->translator->translate('Triggers a metric when a collaborator can be associated with a site visit.');
    }

    /** @inheritDoc */
    public function getTriggeringEvents(): array
    {
        return [OpportunityTriggered::class];
    }

    /** @inheritDoc */
    public function maybeCreateOrUpdateMetrics(Event $event): array
    {
        // Only run this if an opportunity was created on site visit.
        if (!$event instanceof OpportunityTriggered || $event->getTrigger() !== 'site_visit') {
            return [];
        }

        //TODO: SUPPORT COLLABORATOR DETECTION USING PRETTY LINKS
        //TODO: SUPPORT COLLABORATOR DETECTION USING REFERENCE URL
        $collaborator = $this->collaboratorLocatorService->locateUsing(
            $this->collaboratorFromRequest,  // API (headless)
            $this->collaboratorFromUrl       // WordPress (URL-based)
        );

        $result = [];
        if ($collaborator) {
            $distributors = $this->activeDistributorService->getActiveDistributorIds($this->getId(), $collaborator->getId());
            // Thread the visit's opportunity id so metric filters (e.g. skip-already-attributed)
            // can act — a returning, already-bound customer's visit can be suppressed.
            $opportunityId = $event->getOpportunity()->getId();

            foreach ($distributors as $distributor) {
                /** @var Distributor $distributor */
                $result = array_merge(
                    $result,
                    $this->metricTriggerService->triggerMetrics(
                        $distributor, $collaborator, $this->getId(), $opportunityId
                    )
                );
            }
        }

        return $result;
    }

    /** @inheritDoc */
    public static function getId(): string
    {
        return 'referredSiteVisit';
    }
}
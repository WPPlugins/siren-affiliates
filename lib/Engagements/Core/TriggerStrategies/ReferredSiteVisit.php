<?php

namespace Siren\Engagements\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService;
use Siren\Collaborators\Core\Locators\CollaboratorFromRequest;
use Siren\Programs\Core\Models\Program;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy;
use Siren\Engagements\Core\Locators\CollaboratorFromUrl;
use Siren\Engagements\Core\Services\CollaboratorActiveProgramService;
use Siren\Engagements\Core\Services\EngagementTriggerService;
use Siren\Opportunities\Core\Events\OpportunityTriggered;
use Siren\Translations\Core\Services\TranslationService;

class ReferredSiteVisit implements EngagementTriggerStrategy
{
    protected CollaboratorLocatorService $collaboratorLocatorService;
    protected TranslationService $translator;
    protected CollaboratorActiveProgramService $activeProgramService;
    protected EngagementTriggerService $engagementTriggerService;
    protected CollaboratorFromUrl $collaboratorFromUrl;
    protected CollaboratorFromRequest $collaboratorFromRequest;

    public function __construct(
        CollaboratorFromUrl              $collaboratorFromUrl,
        CollaboratorFromRequest          $collaboratorFromRequest,
        CollaboratorLocatorService       $locatorService,
        EngagementTriggerService         $engagementTriggerService,
        TranslationService               $translator,
        CollaboratorActiveProgramService $activeProgramService
    )
    {
        $this->collaboratorFromUrl = $collaboratorFromUrl;
        $this->collaboratorFromRequest = $collaboratorFromRequest;
        $this->engagementTriggerService = $engagementTriggerService;
        $this->activeProgramService = $activeProgramService;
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
        return $this->translator->translate('Triggers an engagement when a collaborator can be associated with a site visit.');
    }

    /** @inheritDoc */
    public function getTriggeringEvents(): array
    {
        return [OpportunityTriggered::class];
    }

    /** @inheritDoc */
    public function maybeCreateOrUpdateEngagements(Event $event): array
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
            $programs = $this->activeProgramService->getActiveProgramIds($this->getId(), $collaborator->getId());

            foreach ($programs as $program) {
                /** @var Program $program */
                $result = array_merge(
                    $result,
                    $this->engagementTriggerService->triggerEngagements(
                        $this->getId(), $program, $collaborator, $event->getOpportunity()
                    )
                );
            }

            // The visit vanished when no active program credited it. Hand the
            // programs the collaborator is enrolled in but that are not active
            // to the trigger service, which turns them away and says why. A
            // visit an active program credited needs no such note, and skips
            // the extra reads.
            if ($result === []) {
                foreach ($this->activeProgramService->getEligibleInactivePrograms($this->getId(), $collaborator->getId()) as $inactive) {
                    $this->engagementTriggerService->triggerEngagements(
                        $this->getId(), $inactive, $collaborator, $event->getOpportunity()
                    );
                }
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
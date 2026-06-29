<?php

namespace Siren\Engagements\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\Program;
use Siren\Conversions\Core\Events\ManualAttributionRequested;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy;
use Siren\Engagements\Core\Services\CollaboratorActiveProgramService;
use Siren\Engagements\Core\Services\EngagementTriggerService;
use Siren\Translations\Core\Services\TranslationService;

class Manual implements EngagementTriggerStrategy
{
    public function __construct(
        protected CollaboratorActiveProgramService $activeProgramService,
        protected EngagementTriggerService         $engagementTriggerService,
        protected TranslationService               $translator
    )
    {

    }

    public function getName(): string
    {
        return $this->translator->translate('Manual Attribution');
    }

    public function getDescription(): string
    {
        return $this->translator->translate('Triggers an engagement when a manager manually attributes a transaction to a collaborator.');
    }

    public function getTriggeringEvents(): array
    {
        return [ManualAttributionRequested::class];
    }

    /**
     * @inheritDoc
     */
    public function maybeCreateOrUpdateEngagements(Event $event): array
    {
        if (!$event instanceof ManualAttributionRequested) {
            return [];
        }

        $programs = $this->activeProgramService->getActiveProgramIds($this->getId(), $event->collaborator->getId());

        // Each program runs its calculation strategy and returns N engagements
        // (one per result). Cascade calcs may produce many; Fixed produces one.
        $engagements = [];
        foreach ($programs as $program) {
            /** @var Program $program */
            $engagements = array_merge(
                $engagements,
                $this->engagementTriggerService->triggerEngagements(
                    $this->getId(), $program, $event->collaborator, $event->opportunity
                )
            );
        }

        return $engagements;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'manual';
    }
}
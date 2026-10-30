<?php

namespace Siren\Engagements\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService;
use Siren\Programs\Core\Models\Program;
use Siren\Commerce\Events\CouponApplied;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy;
use Siren\Engagements\Core\Interfaces\CouponCodeLocator;
use Siren\Engagements\Core\Services\CollaboratorActiveProgramService;
use Siren\Engagements\Core\Services\EngagementTriggerService;
use Siren\Translations\Core\Services\TranslationService;

class BoundCouponUsed implements EngagementTriggerStrategy
{
    protected CollaboratorLocatorService $collaboratorLocatorService;
    protected LoggerStrategy $logger;
    protected CouponCodeLocator $collaboratorFromAlias;
    protected CollaboratorActiveProgramService $activeProgramService;
    protected EngagementTriggerService $engagementTriggerService;
    protected TranslationService $translator;

    public function __construct(
        LoggerStrategy                 $logger,
        CollaboratorLocatorService $locatorService,
        CouponCodeLocator $collaboratorFromAlias,
        CollaboratorActiveProgramService $activeProgramService,
        EngagementTriggerService $engagementTriggerService,
        TranslationService $translator
    )
    {
        $this->engagementTriggerService = $engagementTriggerService;
        $this->activeProgramService = $activeProgramService;
        $this->collaboratorFromAlias = $collaboratorFromAlias;
        $this->logger = $logger;
        $this->collaboratorLocatorService = $locatorService;
        $this->translator = $translator;
    }

    public function getName(): string
    {
        return $this->translator->translate('Coupon code used');
    }

    public function getDescription(): string
    {
        return $this->translator->translate('Triggers an engagement when a collaborator can be associated with a coupon code');
    }

    public function getTriggeringEvents(): array
    {
        return [CouponApplied::class];
    }

    /**
     * @inheritDoc
     */
    public function maybeCreateOrUpdateEngagements(Event $event): array
    {
        if (!$event instanceof CouponApplied) {
            return [];
        }

        $collaborator = $this->collaboratorLocatorService->locateUsing(
            $this->collaboratorFromAlias->setAlias($event->getCode(), $event->getSource())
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
        }

        return $result;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'boundCouponUsed';
    }
}
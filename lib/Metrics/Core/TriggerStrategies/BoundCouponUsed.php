<?php

namespace Siren\Metrics\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Commerce\Events\CouponApplied;

//TODO: MOVE METRICTRIGGERSTRATEGY AND COLLABORATORFROMALIAS TO A SEPARATE PACKAGE SO THIS DOESN'T DEPEND ON METRIC CORE.
use Siren\Engagements\Core\Locators\CollaboratorFromAlias;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Metrics\Core\Services\CollaboratorActiveDistributorService;
use Siren\Metrics\Core\Services\MetricTriggerService;
use Siren\Translations\Core\Services\TranslationService;

class BoundCouponUsed implements MetricTriggerStrategy
{
    protected CollaboratorLocatorService $collaboratorLocatorService;
    protected LoggerStrategy $logger;
    protected CollaboratorFromAlias $collaboratorFromAlias;
    protected CollaboratorActiveDistributorService $activeDistributorService;
    protected MetricTriggerService $metricTriggerService;
    protected TranslationService $translator;

    public function __construct(
        LoggerStrategy                       $logger,
        CollaboratorLocatorService           $locatorService,
        CollaboratorFromAlias                $collaboratorFromAlias,
        CollaboratorActiveDistributorService $activeProgramService,
        MetricTriggerService                 $metricTriggerService,
        TranslationService                   $translator
    )
    {
        $this->metricTriggerService = $metricTriggerService;
        $this->activeDistributorService = $activeProgramService;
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
        return $this->translator->translate('Awards credit when a collaborator can be associated with a coupon code');
    }

    public function getTriggeringEvents(): array
    {
        return [CouponApplied::class];
    }

    public function maybeCreateOrUpdateMetrics(Event $event): array
    {
        if (!$event instanceof CouponApplied) {
            return [];
        }

        $collaborator = $this->collaboratorLocatorService->locateUsing(
            $this->collaboratorFromAlias->setAlias($event->getCode())
        );

        $result = [];
        if ($collaborator) {
            $distributors = $this->activeDistributorService->getActiveDistributorIds($this->getId(), $collaborator->getId());
            // Thread the coupon's opportunity id so metric filters (e.g. skip-already-attributed)
            // can act on the customer behind the coupon use.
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
        return 'boundCouponUsed';
    }
}
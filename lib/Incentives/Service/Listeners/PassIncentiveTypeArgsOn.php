<?php

namespace Siren\Incentives\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Incentives\Core\Events\IncentiveTypeArgsSubmitted;
use Siren\Incentives\Core\Service\IncentiveTypeLocatorService;
use Siren\Incentives\Core\Traits\WithMetadataHandlerEventValidations;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;

/**
 * Passes a program create or update on to the incentive types an edition
 * adds, so each saves its own settings before
 * {@see \Siren\Incentives\Core\Handlers\Interceptors\AttachSecondaryEngagementData}
 * reads them back into the response. Register it ahead of that interceptor.
 *
 * It acts only when ProgramActionEvent::isSingleSave() is true: a Create or
 * an Update that ProgramBulkAction did not raise. A read, a delete or a bulk
 * action carrying `incentiveTypeArgs` writes nothing. It reads the rule from
 * WithMetadataHandlerEventValidations, as every incentive settings
 * interceptor does.
 *
 * @implements CanHandle<ProgramActionEvent>
 */
final class PassIncentiveTypeArgsOn implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    public function __construct(
        private readonly EventStrategy $events,
        private readonly IncentiveTypeLocatorService $incentiveTypeLocator
    ) {
    }

    /**
     * @param ProgramActionEvent $event
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        $this->events->broadcast(new IncentiveTypeArgsSubmitted(
            $event->getProgramId(),
            $this->incentiveTypeLocator->locateIncentiveType($event),
            $event->getRequest()
        ));
    }
}

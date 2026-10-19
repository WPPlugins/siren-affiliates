<?php

namespace Siren\Reporting\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Engagements\Core\Events\EngagementsTriggered;
use Siren\Obligations\Core\Events\ObligationCompleted;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Events\ObligationStatusChanged;
use Siren\Obligations\Service\Rest\Events\ObligationActionEvent;
use Siren\Reporting\Engine\Service\Listeners\UpdateActivityPeriodOnEngagementCreated;
use Siren\Reporting\Engine\Service\Listeners\UpdateBalanceOnObligationChange;
use Siren\Reporting\Engine\Service\Listeners\UpdateEarningsPeriodOnObligationChange;

/**
 * The Reporting engine: the listeners that keep the reporting aggregates
 * current as obligations and engagements change.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        // The reporting aggregates must update on every signal that an
        // obligation has been created, completed, or had its status changed —
        // not just the REST surface. Internally-issued obligations (e.g. the
        // ones produced by a live transaction's auto-approval flow) bypass
        // ObligationActionEvent entirely, so listening only to that event
        // leaves the materialised balances stale.
        $obligationListeners = [
            UpdateBalanceOnObligationChange::class,
            UpdateEarningsPeriodOnObligationChange::class,
        ];

        return [
            ObligationActionEvent::class => $obligationListeners,
            ObligationIssued::class => $obligationListeners,
            ObligationCompleted::class => $obligationListeners,
            ObligationStatusChanged::class => $obligationListeners,
            EngagementsTriggered::class => UpdateActivityPeriodOnEngagementCreated::class,
        ];
    }
}

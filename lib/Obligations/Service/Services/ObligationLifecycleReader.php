<?php

namespace Siren\Obligations\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Events\ObligationCompleted;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Events\ObligationStatusChanged;
use Siren\Obligations\Service\Rest\Events\ObligationActionEvent;

/**
 * Normalises the four obligation lifecycle events into the small set of
 * facts a downstream listener actually needs:
 *
 *  - the obligation id touched by the event
 *  - whether the event represents a creation
 *  - the previous status (for transitions), when known
 *
 * Both reporting listeners (UpdateBalanceOnObligationChange and
 * UpdateEarningsPeriodOnObligationChange) consumed near-identical
 * extraction logic before this helper existed; centralising it keeps the
 * branches in one place and makes the listeners considerably easier to
 * read.
 *
 * The four event shapes:
 *
 *  - ObligationActionEvent   — REST surface (create / update / delete).
 *                               Doesn't carry previous status; REST status
 *                               transitions broadcast a separate
 *                               ObligationStatusChanged event so listeners
 *                               that care about the old bucket get it.
 *  - ObligationIssued        — internal create (e.g. CreateObligationForConversion).
 *  - ObligationCompleted     — fulfillment generation transitions to 'complete';
 *                               carries a pre-update Obligation snapshot whose
 *                               status is the PREVIOUS status.
 *  - ObligationStatusChanged — generic internal/REST transition; carries both
 *                               previous and new status.
 *
 * @see \Siren\Obligations\Core\Events\ObligationIssued
 * @see \Siren\Obligations\Core\Events\ObligationCompleted
 * @see \Siren\Obligations\Core\Events\ObligationStatusChanged
 * @see \Siren\Obligations\Service\Rest\Events\ObligationActionEvent
 * @see \Siren\Fulfillments\Service\Services\FulfillmentGenerationService
 */
class ObligationLifecycleReader
{
    /**
     * Returns the obligation id referenced by the event, or null if the
     * event is not one of the supported obligation lifecycle events.
     *
     * @param Event $event
     * @return int|null
     */
    public function idOf(Event $event): ?int
    {
        if ($event instanceof ObligationActionEvent) {
            return $event->getObligationId();
        }

        if ($event instanceof ObligationIssued || $event instanceof ObligationCompleted) {
            return $event->getObligation()->getId();
        }

        if ($event instanceof ObligationStatusChanged) {
            return $event->getObligationId();
        }

        return null;
    }

    /**
     * Returns true when the event represents the creation of an obligation
     * (REST create or internal ObligationIssued).
     *
     * @param Event $event
     * @return bool
     */
    public function isCreate(Event $event): bool
    {
        if ($event instanceof ObligationActionEvent) {
            return $event->getAction() === ActionTypes::Create;
        }

        return $event instanceof ObligationIssued;
    }

    /**
     * Returns true when the event represents an update or transition that
     * should be processed by listeners interested in status movement.
     *
     * REST creates count as relevant; deletes do not.
     *
     * @param Event $event
     * @return bool
     */
    public function isRelevant(Event $event): bool
    {
        if ($event instanceof ObligationActionEvent) {
            $action = $event->getAction();
            return $action === ActionTypes::Create || $action === ActionTypes::Update;
        }

        return $event instanceof ObligationIssued
            || $event instanceof ObligationCompleted
            || $event instanceof ObligationStatusChanged;
    }

    /**
     * Returns the obligation's status PRIOR to this event, when knowable.
     *
     * Notes per event:
     *   - ObligationActionEvent: REST creates/updates do not carry a previous
     *     status. REST status transitions broadcast a paired
     *     ObligationStatusChanged event for the previous-bucket recalc, so
     *     this branch always returns null.
     *   - ObligationCompleted: the embedded Obligation is a pre-update
     *     snapshot, so its status IS the previous status. The caller is
     *     expected to load the post-update obligation separately.
     *   - ObligationStatusChanged: carried directly on the event.
     *   - ObligationIssued: not a transition — returns null.
     *
     * @param Event $event
     * @return string|null Previous status, or null when not applicable / not known.
     */
    public function previousStatusOf(Event $event): ?string
    {
        if ($event instanceof ObligationCompleted) {
            // The embedded model is a pre-update snapshot; its status is the
            // previous status.
            return $event->getObligation()->getStatus();
        }

        if ($event instanceof ObligationStatusChanged) {
            return $event->getPreviousStatus();
        }

        return null;
    }
}

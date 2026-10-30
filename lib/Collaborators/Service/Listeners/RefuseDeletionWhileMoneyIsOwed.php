<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorDeletionRequested;
use Siren\Collaborators\Core\Exceptions\CollaboratorDeletionRefusedException;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Core\Core\Services\DeletionGuardService;

/**
 * Refuses to permanently delete or erase a collaborator while money is still
 * owed to them.
 *
 * This is the one guard for that. Every path that removes a collaborator asks
 * through {@see CollaboratorDeletionRequested}: the datastore's delete, the
 * bulk permanent delete and a person's erasure request. The domains that hold
 * the money answer the deletion guard: Fulfillments reports approved and draft
 * obligations and unpaid, processing and failed payouts, and Credits reports a
 * credit balance. This listener turns what they report into the refusal, so
 * Collaborators never depends on those domains.
 *
 * @implements CanHandle<CollaboratorDeletionRequested>
 */
class RefuseDeletionWhileMoneyIsOwed implements CanHandle
{
    public function __construct(protected DeletionGuardService $deletionGuard)
    {
    }

    /**
     * @param CollaboratorDeletionRequested $event
     * @throws CollaboratorDeletionRefusedException
     */
    public function handle(Event $event): void
    {
        $blockers = $this->deletionGuard->getBlockers(Collaborator::class, $event->getCollaboratorId());

        if ($blockers === []) {
            return;
        }

        throw new CollaboratorDeletionRefusedException(\esc_html($this->deletionGuard->describe('collaborator', $blockers)));
    }
}

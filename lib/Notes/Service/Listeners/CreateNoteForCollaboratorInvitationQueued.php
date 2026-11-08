<?php

namespace Siren\Notes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorInvitationQueued;
use Siren\Notes\Core\Listeners\RegisterSetupNoteBlueprints as Setup;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Throwable;

/**
 * Notes an invitation to join as a collaborator: who sent it, in the activity
 * of each program and distributor it invites the person to, and of the member
 * who sent it. The note holds no address. The person invited has no record
 * until they accept, and a note never keeps an address that belongs to no
 * record.
 *
 * When the invitation is for a collaborator record that already exists, the
 * note goes in that collaborator's activity too. A failed note is logged and
 * never stops the invitation.
 *
 * @implements CanHandle<Event>
 */
class CreateNoteForCollaboratorInvitationQueued implements CanHandle
{
    /** The most records one note links, so a large invitation's note stays small. */
    public const LINKED_RECORDS = 20;

    public function __construct(
        protected NoteCreateService $notes,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof CollaboratorInvitationQueued) {
            return;
        }

        $invitation = $event->invitation;
        $sources = [];

        if ($event->collaboratorId > 0) {
            $sources[] = ['sourceId' => $event->collaboratorId, 'sourceType' => 'collaborator'];
        }

        foreach ($invitation->programIds as $id) {
            $sources[] = ['sourceId' => (int) $id, 'sourceType' => 'program'];
        }

        foreach ($invitation->distributorIds as $id) {
            $sources[] = ['sourceId' => (int) $id, 'sourceType' => 'distributor'];
        }

        $sources = array_slice($sources, 0, self::LINKED_RECORDS);
        $first = $sources[0] ?? null;
        try {
            $this->notes->createNote(
                Setup::COLLABORATOR_INVITED,
                $first['sourceType'] ?? 'collaborator',
                $first['sourceId'] ?? 0,
                [...$sources, ...$this->member->sources()],
                $this->member->details()
            );
        } catch (Throwable $e) {
            $this->logger->error('Could not note an invitation: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}

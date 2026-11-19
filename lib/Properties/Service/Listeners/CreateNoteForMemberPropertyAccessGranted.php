<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Properties\Core\Events\MemberPropertyAccessGranted;
use Throwable;

/**
 * Records a member gaining access to a Property, in that Property's activity.
 *
 * Links the member whose access changed as the member the note is about
 * ({@see ActingMember::AFFECTED_SOURCE_TYPE}), and the member whose request
 * changed it as the one who acted. Each is named by email when the note is
 * shown, and the note stores no address. Only an admin's request on Siren
 * Cloud changes access, so a change with no member behind it reads as the
 * system's.
 *
 * Notes written before the actor was kept link the member whose access
 * changed as the actor, under {@see RegisterPropertyActivityNoteBlueprints::MEMBER_ACCESS_GRANTED},
 * and still read as they did.
 *
 * @see \Siren\Properties\Core\Events\MemberPropertyAccessGranted
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<MemberPropertyAccessGranted>
 */
class CreateNoteForMemberPropertyAccessGranted implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param MemberPropertyAccessGranted $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                RegisterPropertyActivityNoteBlueprints::MEMBER_ACCESS_GRANTED_BY,
                'property',
                $event->propertyId,
                [
                    ['sourceId' => $event->propertyId, 'sourceType' => 'property'],
                    ...ActingMember::affected($event->userId),
                    ...$this->member->sources(),
                ],
                $this->member->detailsOrSystem()
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}

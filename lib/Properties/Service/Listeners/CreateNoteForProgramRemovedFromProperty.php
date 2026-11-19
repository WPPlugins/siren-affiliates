<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Properties\Core\Events\ProgramRemovedFromProperty;
use Throwable;

/**
 * Records a program leaving a Property.
 *
 * Links the Property and the program, so the note shows in both feeds.
 *
 * Names the member whose request made the change ({@see ActingMember::detailsOrSystem()}).
 * Properties exist only on Siren Cloud, where an API key, a connected site and
 * a webhook sign in no member, so a change with no member behind it reads as
 * the system's.
 *
 * @see \Siren\Properties\Core\Events\ProgramRemovedFromProperty
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<ProgramRemovedFromProperty>
 */
class CreateNoteForProgramRemovedFromProperty implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ProgramRemovedFromProperty $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                RegisterPropertyActivityNoteBlueprints::PROGRAM_REMOVED,
                'property',
                $event->propertyId,
                [
                    ['sourceId' => $event->propertyId, 'sourceType' => 'property'],
                    ['sourceId' => $event->programId, 'sourceType' => 'program'],
                    ...$this->member->sources(),
                ],
                $this->member->detailsOrSystem()
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}

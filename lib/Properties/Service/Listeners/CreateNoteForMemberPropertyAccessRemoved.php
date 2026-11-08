<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Properties\Core\Events\MemberPropertyAccessRemoved;
use Throwable;

/**
 * Records a member losing access to a Property, in that Property's activity.
 *
 * Links the member's user record, so the note names them by email when it is
 * shown. The note stores no address.
 *
 * @see \Siren\Properties\Core\Events\MemberPropertyAccessRemoved
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<MemberPropertyAccessRemoved>
 */
class CreateNoteForMemberPropertyAccessRemoved implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param MemberPropertyAccessRemoved $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                RegisterPropertyActivityNoteBlueprints::MEMBER_ACCESS_REMOVED,
                'property',
                $event->propertyId,
                [
                    ['sourceId' => $event->propertyId, 'sourceType' => 'property'],
                    ['sourceId' => $event->userId, 'sourceType' => 'user'],
                ]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}

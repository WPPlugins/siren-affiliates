<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;

/**
 * Creates a note when a program's status is changed via a REST action.
 *
 * Listens to the ProgramActionEvent (fired by the interceptor chain after
 * bulk or single-item program REST actions), extracts the action and IDs
 * from the request, and creates a note for each affected program.
 *
 * @see \Siren\Programs\Service\Rest\Events\ProgramActionEvent
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForProgramStatusChanged implements CanHandle
{
    /**
     * Program actions that represent a status change worth noting.
     */
    private const STATUS_ACTIONS = [
        'activate' => 'active',
        'deactivate' => 'inactive',
        'restore' => 'inactive',
        'delete' => 'deleted',
    ];

    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the ProgramActionEvent by creating notes for status-change actions.
     *
     * @param ProgramActionEvent $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof ProgramActionEvent) {
            return;
        }

        $request = $event->getRequest();
        $action = $request->getParam('action');

        if (!isset(self::STATUS_ACTIONS[$action])) {
            return;
        }

        $ids = $request->getParam('ids');

        if (!is_array($ids)) {
            return;
        }

        foreach ($ids as $id) {
            $this->createNoteForProgram((int) $id);
        }
    }

    /**
     * Creates a note for a single program status change.
     *
     * @param int $programId The program that changed status.
     * @return void
     */
    protected function createNoteForProgram(int $programId): void
    {
        $sources = [
            ['sourceId' => $programId, 'sourceType' => 'program'],
        ];

        try {
            $this->noteCreateService->createNote(
                'program_status_changed',
                'program',
                $programId,
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}

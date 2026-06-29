<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ProgramGroupConversionTriggered;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates notes for both winning and losing programs in a program group conversion.
 *
 * Records the winner under the winning program, transaction, and opportunity. For
 * each loser, records a separate note so the losing programs' timelines explain
 * why they didn't fire.
 *
 * @see \Siren\Conversions\Core\Events\ProgramGroupConversionTriggered
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForProgramGroupConversionTriggered implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ProgramGroupConversionTriggered $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $winningProgram = $event->getWinningProgram();
        $transaction = $event->getTransaction();
        $opportunityId = $event->getOpportunityId();

        $sources = [
            ['sourceId' => $winningProgram->getId(), 'sourceType' => 'program'],
            ['sourceId' => $transaction->getId(), 'sourceType' => 'transaction'],
            ['sourceId' => $opportunityId, 'sourceType' => 'opportunity'],
        ];

        foreach ($event->getLosingPrograms() as $losingProgram) {
            $sources[] = ['sourceId' => $losingProgram->getId(), 'sourceType' => 'program'];
        }

        try {
            $this->noteCreateService->createNote(
                'program_group_conversion_triggered',
                'program',
                $winningProgram->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}

<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Incentives\Core\Events\SaleRulesUnchecked;
use Siren\Notes\Core\Listeners\RegisterSaleRuleNoteBlueprints;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Engine\Service\Support\CollaboratorNames;
use Throwable;

/**
 * Says on a sale that a program's rewards on it are held, because its sale
 * rules could not tell who placed it, and names everyone the program could
 * have credited, so a manager can decide.
 *
 * One note per program on the sale, linked to the sale's transaction and the
 * program. The names are kept with the note, as they read when it was
 * written.
 *
 * @see RegisterSaleRuleNoteBlueprints
 * @implements CanHandle<SaleRulesUnchecked>
 */
class CreateNoteForSaleRulesUnchecked implements CanHandle
{
    public function __construct(
        protected NoteCreateService $notes,
        protected CollaboratorNames $names,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param SaleRulesUnchecked $event
     */
    public function handle(Event $event): void
    {
        $sources = [['sourceId' => $event->programId, 'sourceType' => 'program']];

        if ($event->transactionId !== null) {
            $sources[] = ['sourceId' => $event->transactionId, 'sourceType' => 'transaction'];
        }

        try {
            $this->notes->createNote(
                $event->transactionId === null ? RegisterSaleRuleNoteBlueprints::UNCHECKED_NO_SALE : RegisterSaleRuleNoteBlueprints::UNCHECKED,
                'program',
                $event->programId,
                $sources,
                ['names' => $this->names->inASentence($event->collaboratorIds)]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e, 'programId' => $event->programId, 'transactionId' => $event->transactionId]);
        }
    }
}

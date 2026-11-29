<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Incentives\Core\Events\DistributorSaleRulesUnchecked;
use Siren\Notes\Core\Listeners\RegisterSaleRuleNoteBlueprints;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Engine\Service\Support\CollaboratorNames;
use Throwable;

/**
 * Says on a sale that a distributor has not counted it, because its sale
 * rules could not tell who placed it, names everyone it has not counted the
 * sale for, and says what counts it.
 *
 * One note per distributor on the sale, linked to the sale's transaction.
 * The distributor's name and the people's names are kept with the note, as
 * they read when it was written.
 *
 * @see RegisterSaleRuleNoteBlueprints
 * @implements CanHandle<DistributorSaleRulesUnchecked>
 */
class CreateNoteForDistributorSaleRulesUnchecked implements CanHandle
{
    public function __construct(
        protected NoteCreateService $notes,
        protected CollaboratorNames $names,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param DistributorSaleRulesUnchecked $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->notes->createNote(
                RegisterSaleRuleNoteBlueprints::DISTRIBUTOR_UNCHECKED,
                'transaction',
                $event->transactionId,
                [['sourceId' => $event->transactionId, 'sourceType' => 'transaction']],
                ['distributorName' => $event->distributorName, 'names' => $this->names->inASentence($event->collaboratorIds)]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e, 'distributorId' => $event->distributorId, 'transactionId' => $event->transactionId]);
        }
    }
}

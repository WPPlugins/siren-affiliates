<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Incentives\Core\Events\EngagementLeftOutOfSale;
use Siren\Notes\Core\Listeners\RegisterSaleRuleNoteBlueprints;
use Siren\Notes\Core\Services\NoteCreateService;
use Throwable;

/**
 * Says why a program's sale rule left an engagement out of a sale, or out
 * of a lead or custom event, which has no sale.
 *
 * One note, linked to the engagement, the sale's transaction, the
 * collaborator and the program, so it shows in the activity of each, on
 * every edition. It names the rule as the builder names it.
 *
 * @see RegisterSaleRuleNoteBlueprints
 * @implements CanHandle<EngagementLeftOutOfSale>
 */
class CreateNoteForEngagementLeftOutOfSale implements CanHandle
{
    public function __construct(
        protected NoteCreateService $notes,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param EngagementLeftOutOfSale $event
     */
    public function handle(Event $event): void
    {
        $engagement = $event->engagement;
        $sources = [
            ['sourceId' => $engagement->getId(), 'sourceType' => 'engagement'],
            ['sourceId' => $engagement->getCollaboratorId(), 'sourceType' => 'collaborator'],
            ['sourceId' => $engagement->getProgramId(), 'sourceType' => 'program'],
        ];

        if ($event->transactionId !== null) {
            $sources[] = ['sourceId' => $event->transactionId, 'sourceType' => 'transaction'];
        }

        try {
            $this->notes->createNote($event->transactionId === null ? RegisterSaleRuleNoteBlueprints::LEFT_OUT_NO_SALE : RegisterSaleRuleNoteBlueprints::LEFT_OUT, 'engagement', $engagement->getId(), $sources, ['ruleLabel' => $event->ruleLabel]);
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e, 'engagementId' => $engagement->getId()]);
        }
    }
}

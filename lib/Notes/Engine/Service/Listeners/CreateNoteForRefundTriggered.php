<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Engine\Service\Support\RefundNoteSources;

/**
 * Creates a note when a refund is triggered for a transaction.
 *
 * Captures the transaction as a note source, with the conversions, obligations
 * and collaborators on it. Refunds typically have
 * downstream effects on payouts and obligations, so visibility is important
 * for explaining "why was this payout reversed?"
 *
 * @see \Siren\Commerce\Events\RefundTriggered
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForRefundTriggered implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected RefundNoteSources $refundSources,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RefundTriggered $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $transaction = $event->getTransaction();

        $sources = [
            ['sourceId' => $transaction->getId(), 'sourceType' => 'transaction'],
            ...$this->refundSources->forTransaction($transaction->getId()),
        ];

        try {
            $this->noteCreateService->createNote(
                'refund_triggered',
                'transaction',
                $transaction->getId(),
                $sources,
                ['refundKind' => $event->getRefund()?->getKind()]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}

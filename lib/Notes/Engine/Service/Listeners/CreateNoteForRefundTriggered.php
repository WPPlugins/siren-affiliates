<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a refund is triggered for a transaction.
 *
 * Captures the transaction as the sole note source. Refunds typically have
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
        ];

        try {
            $this->noteCreateService->createNote(
                'refund_triggered',
                'transaction',
                $transaction->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}

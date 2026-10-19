<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\PartialRefundReceived;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Records a partial refund as a note on its transaction.
 *
 * A partial refund cancels nothing, so without this note the merchant would
 * have no sign it happened. The note sits in the transaction's activity, and
 * the amounts and the reason go to the log.
 *
 * @see \Siren\Commerce\Events\PartialRefundReceived
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<PartialRefundReceived>
 */
class CreateNoteForPartialRefundReceived implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param PartialRefundReceived $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $transaction = $event->getTransaction();

        $this->logger->info('Partial refund received. The commission was left in place.', [
            'transactionId' => $transaction->getId(),
            'source' => $event->getSource(),
            'refundedAmount' => $event->getRefundedAmount(),
            'orderAmount' => $event->getOrderAmount(),
            'reason' => $event->getReason(),
        ]);

        try {
            $this->noteCreateService->createNote(
                'partial_refund_received',
                'transaction',
                $transaction->getId(),
                [['sourceId' => $transaction->getId(), 'sourceType' => 'transaction']]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}

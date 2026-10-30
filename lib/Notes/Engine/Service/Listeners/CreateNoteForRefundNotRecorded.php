<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Engine\Service\Support\RefundNoteWords;
use Siren\Transactions\Core\Events\RefundNotRecorded;
use Throwable;

/**
 * Says on the transaction that a refund of part of it arrived and changed
 * nothing, and why. A redelivered refund that is already recorded gets no
 * second note.
 *
 * @implements CanHandle<RefundNotRecorded>
 */
class CreateNoteForRefundNotRecorded implements CanHandle
{
    public const AMOUNT_UNKNOWN = 'refund_not_recorded_amount_unknown';
    public const NOTHING_LEFT = 'refund_not_recorded_nothing_left';

    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RefundNotRecorded $event
     */
    public function handle(Event $event): void
    {
        $key = match ($event->getReason()) {
            RefundNotRecorded::AMOUNT_UNKNOWN => self::AMOUNT_UNKNOWN,
            RefundNotRecorded::NOTHING_LEFT => self::NOTHING_LEFT,
            default => null,
        };

        $transaction = $event->getTransaction();

        $this->logger->info('A refund of part of a transaction changed nothing.', [
            'transactionId' => $transaction->getId(),
            'refundId' => $event->getRefund()->getReference(),
            'reason' => $event->getReason(),
        ]);

        if ($key === null) {
            return;
        }

        try {
            $this->noteCreateService->createNote(
                $key,
                'transaction',
                $transaction->getId(),
                [['sourceId' => $transaction->getId(), 'sourceType' => 'transaction']],
                [
                    'refundId' => RefundNoteWords::refundPhrase($event->getRefund()->getReference()),
                    'refundSource' => $event->getRefund()->getSource(),
                ]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e, 'transactionId' => $transaction->getId()]);
        }
    }
}

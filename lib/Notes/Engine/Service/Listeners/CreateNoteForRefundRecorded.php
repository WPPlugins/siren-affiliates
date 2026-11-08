<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Engine\Service\Support\RefundNoteSources;
use Siren\Notes\Engine\Service\Support\RefundNoteWords;
use Siren\Transactions\Core\Events\RefundRecorded;
use Throwable;

/**
 * Says on the transaction that a refund was recorded: its id, how much, in
 * which currency, whether it reversed the whole order, and which lines it
 * gave back.
 *
 * @see \Siren\Notes\Core\Listeners\RegisterCoreNoteBlueprints
 * @implements CanHandle<RefundRecorded>
 */
class CreateNoteForRefundRecorded implements CanHandle
{
    public const WHOLE = 'refund_recorded_whole';
    public const PARTIAL = 'refund_recorded_partial';

    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected RefundNoteWords $words,
        protected RefundNoteSources $refundSources,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RefundRecorded $event
     */
    public function handle(Event $event): void
    {
        $transaction = $event->getTransaction();
        $refund = $event->getRefund();

        // An order that ended with no kind carries the id of an earlier refund,
        // if it had one, and this isn't that refund, so its note leaves it out.
        try {
            $this->noteCreateService->createNote(
                $refund->isWhole() ? self::WHOLE : self::PARTIAL,
                'transaction',
                $transaction->getId(),
                [
                    ['sourceId' => $transaction->getId(), 'sourceType' => 'transaction'],
                    ...$this->refundSources->forTransaction($transaction->getId()),
                ],
                [
                    'refundId' => $this->words->refundId($refund->isWhole() && $refund->getKind() === null ? null : $refund->getReference()),
                    'refundAmount' => $this->words->amount($refund->getAmount(), $refund->getUnits()),
                    'refundSource' => $refund->getSource(),
                    'refundLines' => $this->words->lines($refund->getLines()),
                    'refundKind' => $refund->getKind(),
                ]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e, 'transactionId' => $transaction->getId()]);
        }
    }
}

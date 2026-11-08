<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Fulfillments\Core\Services\UnsentPayoutService;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Engine\Service\Support\RefundNoteSources;
use Siren\Notes\Engine\Service\Support\RefundNoteWords;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Transactions\Core\Events\RefundRecorded;
use Throwable;

/**
 * Says on the transaction when a refund of the whole order came after some
 * of its rewards were paid out.
 *
 * A reward in a payout that was sent is committed, so a refund leaves it as
 * it is. This note is the only trace of that on the sale. A refund of part
 * of the order says the same through
 * {@see CreateNotesForObligationsRecalculated}.
 *
 * @implements CanHandle<RefundRecorded>
 */
class CreateNoteForRefundAfterPayout implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ConversionDatastore $conversions,
        protected ObligationDatastore $obligations,
        protected UnsentPayoutService $unsentPayouts,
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
        if (!$event->isWhole()) {
            return;
        }

        $transactionId = $event->getTransaction()->getId();
        $paid = [];

        try {
            /** @var Conversion[] $conversions */
            $conversions = $this->conversions->andWhere([
                ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
            ]);

            foreach ($conversions as $conversion) {
                $obligationId = $conversion->getObligationId();

                if ($obligationId === null) {
                    continue;
                }

                try {
                    /** @var Obligation $obligation */
                    $obligation = $this->obligations->find($obligationId);
                } catch (RecordNotFoundException $e) {
                    continue;
                }

                if ($this->unsentPayouts->isCommitted($obligation)) {
                    $paid[$obligation->getId()] = (int) $obligation->getPayoutId();
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return;
        }

        if ($paid === []) {
            return;
        }

        $refund = $event->getRefund();

        // An order that ended with no kind carries the id of an earlier refund,
        // if it had one, and this isn't that refund, so its note leaves it out.
        try {
            $this->noteCreateService->createNote(
                CreateNotesForObligationsRecalculated::AFTER_PAYOUT,
                'transaction',
                $transactionId,
                [
                    ['sourceId' => $transactionId, 'sourceType' => 'transaction'],
                    ...$this->refundSources->forTransaction($transactionId),
                ],
                [
                    'refundId' => $this->words->refundId($refund->getKind() === null ? null : $refund->getReference()),
                    'changeDate' => $this->words->date($refund->getRefundedAt()),
                    'paidIds' => $this->words->ids(array_keys($paid)),
                    'paidWhere' => $this->words->paidWhere(array_values($paid)),
                    'refundKind' => $refund->getKind(),
                ]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e, 'transactionId' => $transactionId]);
        }
    }
}

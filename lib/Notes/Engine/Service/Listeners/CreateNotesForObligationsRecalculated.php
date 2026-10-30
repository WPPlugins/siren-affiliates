<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Engine\Service\Support\RefundNoteWords;
use Siren\Obligations\Core\Events\ObligationsRecalculated;
use Siren\Obligations\Core\Models\ObligationSupersession;
use Throwable;

/**
 * Records why a sale's rewards changed after a refund of part of it.
 *
 * - On each rejected obligation: why it was rejected, when, by which refund,
 *   and which obligation replaced it, or that none did because the reward
 *   now comes to nothing.
 * - On each new obligation: which obligation it replaces, and why.
 * - On the transaction: what was rejected and what was made, and, when some
 *   rewards were already paid out, that the change came after the payout and
 *   those rewards stay as they are.
 *
 * @see \Siren\Notes\Core\Listeners\RegisterCoreNoteBlueprints
 * @implements CanHandle<ObligationsRecalculated>
 */
class CreateNotesForObligationsRecalculated implements CanHandle
{
    public const SUPERSEDED = 'obligation_superseded_after_refund';
    public const SUPERSEDED_WITHOUT_REPLACEMENT = 'obligation_superseded_after_refund_without_replacement';
    public const SUPERSEDES = 'obligation_supersedes_after_refund';
    public const RECALCULATED = 'obligations_recalculated_after_refund';
    public const REJECTED_WITHOUT_REPLACEMENT = 'obligations_rejected_after_refund';
    public const UNCHANGED = 'obligations_unchanged_after_refund';
    public const AFTER_PAYOUT = 'refund_after_payout';

    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected RefundNoteWords $words,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ObligationsRecalculated $event
     */
    public function handle(Event $event): void
    {
        $transactionId = $event->getTransaction()->getId();
        $change = $event->getChange();
        $common = [
            'refundId' => $this->words->refundId($change->getReference()),
            'changeDate' => $this->words->date($change->getOccurredAt()),
        ];

        $rejected = [];
        $created = [];

        foreach ($event->getSupersessions() as $supersession) {
            $rejected[] = $supersession->getSupersededObligationId();
            $this->noteOnRejected($event, $supersession, $transactionId, $common);

            if ($supersession->getSupersedingObligationId() !== null) {
                $created[] = $supersession->getSupersedingObligationId();
                $this->noteOnReplacement($event, $supersession, $transactionId, $common);
            }
        }

        $transactionSource = [['sourceId' => $transactionId, 'sourceType' => 'transaction']];

        if ($rejected !== [] && $created === []) {
            $this->create(self::REJECTED_WITHOUT_REPLACEMENT, $transactionId, $transactionSource, $common + [
                'rejectedIds' => $this->words->ids($rejected),
            ]);
        } elseif ($rejected !== []) {
            $this->create(self::RECALCULATED, $transactionId, $transactionSource, $common + [
                'rejectedIds' => $this->words->ids($rejected),
                'createdIds' => $this->words->ids($created),
            ]);
        } elseif ($event->getUnchanged() !== [] && $event->getPaid() === []) {
            $this->create(self::UNCHANGED, $transactionId, $transactionSource, $common + [
                'unchangedIds' => $this->words->ids($event->getUnchanged()),
            ]);
        }

        if ($event->getPaid() !== []) {
            $this->create(self::AFTER_PAYOUT, $transactionId, $transactionSource, $common + [
                'paidIds' => $this->words->ids(array_keys($event->getPaid())),
                'paidWhere' => $this->words->paidWhere(array_values($event->getPaid())),
            ]);
        }
    }

    /**
     * @param array<string, string> $common
     */
    protected function noteOnRejected(ObligationsRecalculated $event, ObligationSupersession $supersession, int $transactionId, array $common): void
    {
        $id = $supersession->getSupersededObligationId();
        $replacement = $supersession->getSupersedingObligationId();

        $this->create(
            $replacement === null ? self::SUPERSEDED_WITHOUT_REPLACEMENT : self::SUPERSEDED,
            $id,
            $this->sources($event, $id, $transactionId),
            $common + ($replacement === null ? [] : ['replacementId' => (string) $replacement]),
            'obligation'
        );
    }

    /**
     * @param array<string, string> $common
     */
    protected function noteOnReplacement(ObligationsRecalculated $event, ObligationSupersession $supersession, int $transactionId, array $common): void
    {
        $id = (int) $supersession->getSupersedingObligationId();

        $this->create(
            self::SUPERSEDES,
            $id,
            $this->sources($event, $id, $transactionId),
            $common + ['supersededId' => (string) $supersession->getSupersededObligationId()],
            'obligation'
        );
    }

    /**
     * @return list<array{sourceId: int, sourceType: string}>
     */
    protected function sources(ObligationsRecalculated $event, int $obligationId, int $transactionId): array
    {
        $sources = [
            ['sourceId' => $obligationId, 'sourceType' => 'obligation'],
            ['sourceId' => $transactionId, 'sourceType' => 'transaction'],
        ];

        $conversionId = $event->getConversionId($obligationId);

        if ($conversionId !== null) {
            $sources[] = ['sourceId' => $conversionId, 'sourceType' => 'conversion'];
        }

        return $sources;
    }

    /**
     * @param list<array{sourceId: int, sourceType: string}> $sources
     * @param array<string, string> $details
     */
    protected function create(string $key, int $creationSourceId, array $sources, array $details, string $creationSource = 'transaction'): void
    {
        try {
            $this->noteCreateService->createNote($key, $creationSource, $creationSourceId, $sources, $details);
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e, 'noteKey' => $key, 'sourceId' => $creationSourceId]);
        }
    }
}

<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Obligations\Core\Enums\ObligationHoldReasons;
use Siren\Obligations\Core\Events\RewardHeldForReview;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Says on each held reward why it waits for an admin.
 *
 * One note per reward, linked to the reward, its conversion, the sale's
 * transaction, the program and the collaborator, so it shows in the activity
 * of each. A reward held for a sale in a currency its program does not pay in
 * names both currencies, and which action settles it.
 *
 * @see RewardHeldForReview
 * @see \Siren\Notes\Core\Listeners\RegisterCoreNoteBlueprints
 * @implements CanHandle<RewardHeldForReview>
 */
class CreateNoteForRewardHeldForReview implements CanHandle
{
    /** The note on a reward held for a sale in a currency its program does not pay in. */
    public const FOREIGN_CURRENCY = 'reward_held_for_currency_review';

    /** The note on a reward held for any other reason. */
    public const HELD = 'reward_held_for_review';

    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ConversionDatastore $conversions,
        protected EngagementDatastore $engagements,
        protected TransactionDetailDatastore $details,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RewardHeldForReview $event
     */
    public function handle(Event $event): void
    {
        $saleCurrencies = $event->transactionId === null ? [] : $this->saleCurrencies($event->transactionId);

        foreach ($event->obligations as $obligation) {
            $conversionId = $event->conversionIds[$obligation->getId()] ?? null;

            $sources = [
                ['sourceId' => $obligation->getId(), 'sourceType' => 'obligation'],
                ['sourceId' => $obligation->getCollaboratorId(), 'sourceType' => 'collaborator'],
            ];

            if ($conversionId !== null) {
                $sources[] = ['sourceId' => $conversionId, 'sourceType' => 'conversion'];

                $programId = $this->programOf($conversionId);

                if ($programId !== null) {
                    $sources[] = ['sourceId' => $programId, 'sourceType' => 'program'];
                }
            }

            if ($event->transactionId !== null) {
                $sources[] = ['sourceId' => $event->transactionId, 'sourceType' => 'transaction'];
            }

            $foreignCurrency = $obligation->getHoldReason() === ObligationHoldReasons::ForeignCurrency;

            try {
                $this->noteCreateService->createNote(
                    $foreignCurrency ? self::FOREIGN_CURRENCY : self::HELD,
                    'obligation',
                    $obligation->getId(),
                    $sources,
                    $foreignCurrency ? [
                        'saleCurrency' => $this->foreignTo($obligation, $saleCurrencies),
                        'programCurrency' => strtoupper($obligation->getAwardType()),
                    ] : []
                );
            } catch (Throwable $e) {
                $this->logger->error($e->getMessage(), ['exception' => $e, 'obligationId' => $obligation->getId()]);
            }
        }
    }

    /**
     * The currencies the sale's lines name, upper case, each once.
     *
     * @return list<string>
     */
    protected function saleCurrencies(int $transactionId): array
    {
        try {
            /** @var TransactionDetail[] $lines */
            $lines = $this->details->getDetailsForTransactionId($transactionId);
        } catch (DatastoreErrorException $e) {
            // The note still says the reward is held, without naming the
            // sale's currency.
            $this->logger->logException($e);

            return [];
        }

        $currencies = [];

        foreach ($lines as $line) {
            $units = strtoupper(trim($line->getUnits()));

            if ($units !== '') {
                $currencies[$units] = $units;
            }
        }

        return array_values($currencies);
    }

    /**
     * The sale's currencies other than the reward's own, as words.
     *
     * @param list<string> $saleCurrencies
     */
    protected function foreignTo(Obligation $obligation, array $saleCurrencies): ?string
    {
        $foreign = array_values(array_diff($saleCurrencies, [strtoupper($obligation->getAwardType())]));

        return $foreign === [] ? null : implode(', ', $foreign);
    }

    protected function programOf(int $conversionId): ?int
    {
        try {
            /** @var Conversion $conversion */
            $conversion = $this->conversions->find($conversionId);
            /** @var Engagement $engagement */
            $engagement = $this->engagements->find($conversion->getEngagementId());

            return $engagement->getProgramId();
        } catch (RecordNotFoundException $e) {
            // The record is gone. The note goes without the program.
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }
}

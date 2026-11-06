<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Services\ProgramsFromConversionTypeService;
use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Conversions\Core\Interfaces\ConversionAwardStrategy;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Obligations\Core\Services\RewardEarnedAnnouncer;
use Siren\Transactions\Core\Exceptions\TransactionAlreadyRecorded;
use Siren\Transactions\Core\Services\TransactionCreateService;

/**
 * @implements CanHandle<ConversionInitialized>
 */
class BuildConversions implements CanHandle
{
    protected ProgramsFromConversionTypeService $programsFromConversionTypeService;
    protected LoggerStrategy $logger;
    protected IncentiveStorageService $incentiveStorageService;
    protected TransactionCreateService $transactionCreateService;
    protected ConversionAwardStrategy $conversionAwardStrategy;
    protected RewardEarnedAnnouncer $rewards;

    public function __construct(
        ProgramsFromConversionTypeService $programsFromConversionTypeService,
        IncentiveStorageService $incentiveStorageService,
        LoggerStrategy $logger,
        TransactionCreateService $transactionCreateService,
        ConversionAwardStrategy $conversionAwardStrategy,
        RewardEarnedAnnouncer $rewards
    )
    {
        $this->rewards = $rewards;
        $this->transactionCreateService = $transactionCreateService;
        $this->incentiveStorageService = $incentiveStorageService;
        $this->programsFromConversionTypeService = $programsFromConversionTypeService;
        $this->logger = $logger;
        $this->conversionAwardStrategy = $conversionAwardStrategy;
    }

    private function shouldRun(Program $program)
    {
        $incentiveType = $this->incentiveStorageService->get($program->getIncentiveType());

        return $incentiveType->shouldRun($program);
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        //TODO: OPTIMIZE THIS HANDLER TO RUN IN A BACKGROUND TASK.
        try {
            //FIXME: DO WE ACTUALLY NEED TO MAKE AN ALLOW LIST FOR CONVERSION TYPE?
            $programs = $this->programsFromConversionTypeService->getProgramsForConversionType($event->getConversionType());
            $programs = Arr::filter($programs, fn(Program $program) => $this->shouldRun($program));

            // No program takes this conversion, so nothing is awarded. A
            // sale's transaction is already recorded by RecordSale, so the
            // gate decides awards only.
            if (empty($programs)) {
                return;
            }

            // A sale and a manual credit carry their recorded transaction.
            // The lines are written here only for a caller that passes
            // details, such as a lead.
            if($event->getTransaction()){
                $transaction = $event->getTransaction();
            }else {
                $transaction = $this->transactionCreateService->maybeCreateTransaction($event->getTransactionDetails(), $event->getBindingId(), $event->getBindingDataType());
            }

            // Delegate to the strategy to award conversions. The rewards the
            // sale earns across programs are announced once per collaborator.
            $this->rewards->forSale(
                $transaction?->getId(),
                $event->getOpportunityId(),
                fn() => $this->conversionAwardStrategy->awardConversions($programs, $event, $transaction)
            );
        } catch (TransactionAlreadyRecorded $e) {
            // Another delivery of this order recorded it while this one was
            // in flight. That delivery awards the conversions. Awarding them
            // here as well is the double count the unique key exists to stop.
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}

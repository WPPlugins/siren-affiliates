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

            // If there's no programs compatible with this conversion, don't track it.
            if (empty($programs)) {
                return;
            }

            // Get or create the transaction associated with this conversion.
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

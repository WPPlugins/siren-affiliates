<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Obligations\Core\Services\RewardEarnedAnnouncer;
use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Services\ProgramsFromConversionTypeService;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Conversions\Core\Events\ConversionRenewed;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Conversions\Core\Events\RenewedConversionsAwarded;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Services\TransactionCreateService;

/**
 * @extends CanHandle<ConversionRenewed>
 */
class RenewConversions implements CanHandle
{
    protected EventStrategy                     $eventStrategy;
    protected ProgramDatastore                  $programDatastore;
    protected LoggerStrategy                    $logger;
    protected IncentiveResolverStorageService   $incentiveResolverStorageService;
    protected IncentiveStorageService           $incentiveStorageService;
    protected TransactionCreateService              $transactionCreateService;
    protected ProgramsFromConversionTypeService $programsFromConversionTypeService;

  public function __construct(
        EventStrategy                     $eventStrategy,
        IncentiveResolverStorageService   $incentiveResolverStorageService,
        IncentiveStorageService           $incentiveStorageService,
        ProgramDatastore                  $collaboratorGroupDatastore,
        LoggerStrategy                    $logger,
        TransactionCreateService          $transactionCreateService,
        ProgramsFromConversionTypeService $programsFromConversionTypeService,
        protected RewardEarnedAnnouncer $rewards
    )
    {
      $this->transactionCreateService = $transactionCreateService;
        $this->programsFromConversionTypeService = $programsFromConversionTypeService;
        $this->incentiveStorageService = $incentiveStorageService;
        $this->eventStrategy = $eventStrategy;
        $this->programDatastore = $collaboratorGroupDatastore;
        $this->incentiveResolverStorageService = $incentiveResolverStorageService;
        $this->logger = $logger;
    }

    private function shouldRun(Program $program, string $conversionType): bool
    {
        $incentiveType = $this->incentiveStorageService->get($program->getIncentiveType());

        if (!$incentiveType) {
            return false;
        }

        return in_array($conversionType, $incentiveType->getConversionTypes(), true)
            && $incentiveType->shouldRun($program);
    }

    /**
     * @param Engagement[] $engagements
     * @return Program[]
     * @throws DatastoreErrorException
     */
    protected function getPrograms(array $engagements, string $conversionType): array
    {
        $programs = $this->programDatastore->findMultiple(Arr::unique(Arr::pluck($engagements, 'programId')));

        return Arr::filter(
            $programs,
            fn(Program $program) => $this->programsFromConversionTypeService->isConversionTypeSelected($program, $conversionType)
                && $this->shouldRun($program, $conversionType)
        );
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof ConversionRenewed) {
            return;
        }

        try {
            $conversionType = $event->getConversionType();
            $programs = $this->getPrograms($event->getOriginalEngagements(), $conversionType);

            if (empty($programs)) {
                return;
            }

            // The rewards the renewal earns across programs are announced
            // once per collaborator.
            $this->rewards->forSale(
                $event->getTransaction()->getId(),
                null,
                fn() => $this->renew($programs, $event, $conversionType)
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @param Program[] $programs
     * @throws DatastoreErrorException
     */
    protected function renew(array $programs, ConversionRenewed $event, string $conversionType): void
    {
        foreach ($programs as $program) {
            $incentiveType = $this->incentiveStorageService->get($program->getIncentiveType());
            $resolverType = $this->incentiveResolverStorageService->get($program->getIncentiveResolverType());

            if (!$incentiveType) {
                return;
            }

            $programEngagements = Arr::filter($event->getOriginalEngagements(), fn(Engagement $engagement) => $engagement->getProgramId() === $program->getId());
            $renewedConversions = $incentiveType->renewConversions($programEngagements, $event->getTransaction(), $event->getConversionType());

            if (!empty($renewedConversions)) {
                $this->eventStrategy->broadcast(new RenewedConversionsAwarded(
                    $renewedConversions,
                    $programEngagements,
                    $event->getTransaction(),
                    $incentiveType,
                    $resolverType,
                    $program,
                    $conversionType
                ));
            }
        }
    }
}

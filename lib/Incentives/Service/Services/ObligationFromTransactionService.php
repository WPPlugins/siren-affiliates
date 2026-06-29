<?php

namespace Siren\Incentives\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Amount;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\Transaction;

class ObligationFromTransactionService
{
    protected ConversionDatastore $conversionDatastore;
    protected LoggerStrategy $logger;
    protected ObligationDatastore $obligationDatastore;
    protected TransactionDetailDatastore $transactionDetailDatastore;
    protected CurrencyProviderService    $currencyProviderService;
    protected ConfigDatastore            $configDatastore;
    private EngagementDatastore $engagementDatastore;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected ProgramDatastore $programDatastore;
    protected EventStrategy $eventStrategy;

    public function __construct(
			ConversionDatastore        $conversionDatastore,
			ObligationDatastore        $obligationDatastore,
			EngagementDatastore        $engagementDatastore,
			TransactionDetailDatastore $transactionDetailDatastore,
			CurrencyProviderService    $currencyProviderService,
			ConfigDatastore            $configDatastore,
            ProgramDatastore $programDatastore,
            CollaboratorDatastore $collaboratorDatastore,
            EventStrategy              $eventStrategy,
			LoggerStrategy             $logger
    )
    {
        $this->programDatastore = $programDatastore;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->logger = $logger;
        $this->conversionDatastore = $conversionDatastore;
        $this->obligationDatastore = $obligationDatastore;
        $this->transactionDetailDatastore = $transactionDetailDatastore;
        $this->currencyProviderService = $currencyProviderService;
        $this->configDatastore = $configDatastore;
        $this->engagementDatastore = $engagementDatastore;
        $this->eventStrategy = $eventStrategy;
    }

    /**
     * Attempts to create an obligation from a conversion and transaction if the calculated amount is valid.
     *
     * @param int|null $conversionId The unique identifier of the conversion, or null if unavailable.
     * @param Amount|null $obligationAmount The calculated obligation amount, or null if unavailable.
     * @param bool $renewal Whether this obligation is for a renewal (true) or initial conversion (false).
     * @return Obligation|null The created obligation instance, or null if creation is not possible or fails.
     * @see Incentive::maybeCreateObligation()
     * @see Incentive::maybeRenewObligation()
     */
    public function maybeCreateObligation(?int $conversionId, ?Amount $obligationAmount, bool $renewal): ?Obligation
    {
        if (is_null($conversionId) || is_null($obligationAmount) || $obligationAmount->getValue() <= 0) {
            return null;
        }

        try {
            /** @var Conversion $conversion */
            $conversion = $this->conversionDatastore->find($conversionId);

            /** @var Engagement $engagement */
            $engagement = $this->engagementDatastore->find($conversion->getEngagementId());

            /** @var Collaborator $collaborator */
            $collaborator = $this->collaboratorDatastore->find($engagement->getCollaboratorId());

            /** @var Program $program */
            $program = $this->programDatastore->find($engagement->getProgramId());
        } catch (RecordNotFoundException $e) {
            return null;
        }

        if(!$renewal && $engagement->getStatus() !== 'active'){
            return null;
        }

        // Bail if anything is inactive.
        if(
            $program->getStatus() !== 'active' ||
            $collaborator->getStatus() !== 'active'
        ){
            return null;
            //TODO: CAPTURE THIS IN THE NOTES API.
        }

        try {
            /** @var Obligation $obligation */
            $obligation = $this->obligationDatastore->create([
                'collaboratorId' => $engagement->getCollaboratorId(),
                'status' => 'draft',
                'awardType' => $obligationAmount->getCurrency()->getId(),
                'value' => $obligationAmount->getValue(),
            ]);

            // Broadcast the canonical "an obligation has been issued" signal
            // so downstream listeners (notes, reporting balances, conversion
            // binding, etc.) react to internally-issued obligations the same
            // as REST-issued ones.
            $this->eventStrategy->broadcast(new ObligationIssued($obligation, $conversionId));

            return $obligation;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }
}
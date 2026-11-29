<?php

namespace Siren\Incentives\Service\Services;

use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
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
use Siren\Obligations\Core\Enums\ObligationHoldReasons;
use Siren\Obligations\Core\Enums\RewardNotIssuedReasons;
use Siren\Obligations\Core\Services\RewardNotIssuedAnnouncer;
use Siren\Obligations\Core\Services\RewardHolds;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Services\TestSaleContext;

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
    protected RewardHolds $holds;

    /**
     * @param RewardHolds|null $holds The holds asked for while the reward was worked out. The container always supplies it.
     * @param TestSaleContext|null $testSales Whether a test sale is being recorded. The container always supplies it.
     * @param RewardNotIssuedAnnouncer|null $unissued Says why a conversion got no reward. The container always supplies it.
     */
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
			LoggerStrategy             $logger,
            ?RewardHolds               $holds = null,
            protected ?TestSaleContext $testSales = null,
            protected ?RewardNotIssuedAnnouncer $unissued = null
    )
    {
        $this->holds = $holds ?? new RewardHolds();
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
        // A null amount means the resolver did not pick this engagement as
        // the winner (e.g. a single-winner resolver's loser), so it earns
        // nothing, ever, including on renewals. A real Amount means it won,
        // however little the reward comes to.
        // A hold asked for while the reward was worked out belongs to this
        // reward alone. Take it now, so a reward that comes to nothing does
        // not leave it behind.
        $holdReason = is_null($conversionId) ? null : $this->holds->take($conversionId);

        // Every reward of a test sale is held as one, whatever else asked
        // for a hold, so it is never approved automatically or paid.
        if ($this->testSales?->isActive()) {
            $holdReason = ObligationHoldReasons::TestSale;
        }

        if (is_null($conversionId) || (!is_null($obligationAmount) && $obligationAmount->getValue() < 0)) {
            return null;
        }

        // The resolver did not pick this engagement. The conversion is a
        // near miss when another engagement was picked instead.
        if (is_null($obligationAmount)) {
            if (!$renewal) {
                $this->announceWhenAnotherEngagementWon($conversionId);
            }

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
            $this->unissued?->announce($conversion, $engagement, RewardNotIssuedReasons::EngagementNotActive, $engagement->getStatus());

            return null;
        }

        // Bail if anything is inactive. The conversion stays recorded, and
        // the activity notes say why it has no reward.
        if($program->getStatus() !== 'active'){
            $this->unissued?->announce($conversion, $engagement, RewardNotIssuedReasons::ProgramInactive, $program->getStatus());

            return null;
        }

        if(!CollaboratorAvailabilityService::earns($collaborator->getStatus())){
            $this->unissued?->announce($conversion, $engagement, RewardNotIssuedReasons::CollaboratorInactive, $collaborator->getStatus());

            return null;
        }

        // A reward of nothing, such as a share of a free trial's $0 first
        // payment, owes nothing, so it gets no obligation and the merchant
        // never sees a $0 reward or payout. The sale and its conversions are
        // still recorded, so rules that count orders still see it. The win
        // is kept on the conversion instead, so the subscription's renewals
        // pay this collaborator. A renewal's own win is never looked up.
        if ($obligationAmount->getValue() === 0) {
            if (!$renewal) {
                $this->recordWinOfNothing($conversion);
                $this->unissued?->announce($conversion, $engagement, RewardNotIssuedReasons::RewardOfNothing);
            }

            return null;
        }

        try {
            /** @var Obligation $obligation */
            // A held reward is a draft like any other, and carries why it
            // waits for an admin. See ObligationHoldReasons.
            $obligation = $this->obligationDatastore->create([
                'collaboratorId' => $engagement->getCollaboratorId(),
                'status' => 'draft',
                'awardType' => $obligationAmount->getCurrency()->getId(),
                'value' => $obligationAmount->getValue(),
            ] + ($holdReason === null ? [] : ['holdReason' => $holdReason]));

            // Broadcast the canonical "an obligation has been issued" signal
            // so downstream listeners (notes, reporting balances, conversion
            // binding, etc.) react to internally-issued obligations the same
            // as REST-issued ones.
            $this->eventStrategy->broadcast(new ObligationIssued($obligation, $conversionId, $conversion->getTransactionId(), $program->getId()));

            return $obligation;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }

    /**
     * Says why a conversion got no reward when the program chose another
     * engagement for the sale, which is when the opportunity holds more than
     * one active engagement in the program.
     *
     * A conversion whose lookups fail, or that has no rival, says nothing,
     * since nothing shows it was passed over.
     */
    protected function announceWhenAnotherEngagementWon(int $conversionId): void
    {
        if ($this->unissued === null) {
            return;
        }

        try {
            /** @var Conversion $conversion */
            $conversion = $this->conversionDatastore->find($conversionId);

            /** @var Engagement $engagement */
            $engagement = $this->engagementDatastore->find($conversion->getEngagementId());

            if ($this->engagementDatastore->getActiveEngagementCount($engagement->getOpportunityId(), $engagement->getProgramId()) < 2) {
                return;
            }
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return;
        }

        $this->unissued->announce($conversion, $engagement, RewardNotIssuedReasons::AnotherEngagementChosen);
    }

    /**
     * Marks the conversion as having won a reward of nothing.
     *
     * @see Conversion::wonZeroReward()
     * @see \Siren\Conversions\Engine\Core\Services\RenewalEngagementLocator
     */
    protected function recordWinOfNothing(Conversion $conversion): void
    {
        if ($conversion->wonZeroReward()) {
            return;
        }

        try {
            $this->conversionDatastore->update($conversion->getId(), ['wonZeroReward' => 1]);
        } catch (DatastoreErrorException $e) {
            // The sale is recorded and owes nothing either way. What is lost
            // is the renewals' link to this collaborator, so it is logged with
            // the conversion that needs it.
            $this->logger->logException($e, sprintf('Conversion %d won a reward of nothing, but the win could not be recorded.', $conversion->getId()));
        }
    }
}

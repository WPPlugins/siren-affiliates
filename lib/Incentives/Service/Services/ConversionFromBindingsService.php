<?php

namespace Siren\Incentives\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Core\Services\OccurredAtContext;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Services\SaleRuleCheck;
use Siren\Programs\Core\Services\ProgramAvailabilityService;
use Siren\Transactions\Core\Models\Transaction;

class ConversionFromBindingsService
{
    /** The conversion type of a sale, the one every sale rule judges. */
    protected const SALE = 'sale';

    protected ConversionDatastore $conversionDatastore;
    protected EngagementDatastore $engagementDatastore;
    protected LoggerStrategy $logger;
    protected DateFormatterService $dateFormatterService;
    protected CollaboratorAvailabilityService $collaboratorAvailability;
    protected ProgramAvailabilityService $programAvailability;

    public function __construct(
        ConversionDatastore  $conversionDatastore,
        EngagementDatastore  $engagementDatastore,
        LoggerStrategy       $logger,
        DateFormatterService $dateFormatterService,
        CollaboratorAvailabilityService $collaboratorAvailability,
        ProgramAvailabilityService $programAvailability,
        protected ?SaleRuleCheck $saleRules = null
    )
    {
        $this->collaboratorAvailability = $collaboratorAvailability;
        $this->programAvailability = $programAvailability;
        $this->dateFormatterService = $dateFormatterService;
        $this->logger = $logger;
        $this->conversionDatastore = $conversionDatastore;
        $this->engagementDatastore = $engagementDatastore;
    }

    /**
     * @param int $opportunityId
     * @param int $programId
     * @param string $conversionType
     * @param string[] $validTypes
     * @param Transaction|null $transaction
     * @return Conversion[]
     */
    public function maybeCreateConversions(int $opportunityId, int $programId, string $conversionType, array $validTypes, ?Transaction $transaction = null): array
    {
        if (!in_array($conversionType, $validTypes)) {
            return [];
        }

        try {
            $bindings = $this->engagementDatastore->getBindings($opportunityId, $programId);
        } catch (\Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException $e) {
            return [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        if (empty($bindings)) {
            return [];
        }

        if ($this->saleRules === null) {
            return $this->createConversionsFromBindings($bindings, $conversionType, $transaction);
        }

        // The program's sale rules run on a sale. On a lead or a custom
        // event, only the rules that judge every conversion run, such as the
        // first rule. Each engagement a rule leaves out is cancelled before
        // the resolver reads the active ones, and gets no conversion.
        $transactionId = $transaction?->getId();
        $verdict = $conversionType === self::SALE
            ? $this->saleRules->judge($programId, $opportunityId, $transactionId, array_values($bindings))
            : $this->saleRules->judgeOtherConversion($programId, $opportunityId, $transactionId, array_values($bindings));
        $verdict = $this->saleRules->leaveOut($verdict, $transactionId);
        $conversions = $this->createConversionsFromBindings($verdict->kept(), $conversionType, $transaction);
        $this->saleRules->holdIfUnchecked($verdict, $conversions, $programId, $transactionId);

        return $conversions;
    }

    /**
     * @param Engagement[] $bindings
     * @param string $conversionType
     * @param string[] $validTypes
     * @param Transaction|null $transaction
     * @return Conversion[]
     */
    public function renewConversions(array $bindings, string $conversionType, array $validTypes, ?Transaction $transaction = null): array
    {
        if (!in_array($conversionType, $validTypes)) {
            return [];
        }

        if(empty($bindings)){
            return [];
        }

        return $this->createConversionsFromBindings($bindings, $conversionType, $transaction);
    }

    /**
     * @param array $engagements
     * @param string $conversionType
     * @param Transaction|null $transaction
     * @return array
     */
    private function createConversionsFromBindings(array $engagements, string $conversionType, ?Transaction $transaction): array
    {
        $conversions = [];
        $created = $this->dateFormatterService->getDateStringOrNull(OccurredAtContext::recordNow());
        foreach ($engagements as $engagement) {
            try {
                // An engagement can outlive its collaborator or its program.
                // Either one may be in the trash or deleted while the
                // engagement is still active. Such an engagement used to
                // convert anyway and leave a conversion with no reward behind
                // it, so it is skipped here.
                if (
                    $this->collaboratorAvailability->isGone($engagement->getCollaboratorId())
                    || $this->programAvailability->isGone($engagement->getProgramId())
                ) {
                    continue;
                }

                /** @var Conversion $conversion */
                $conversions[] = $this->conversionDatastore->create(Arr::whereNotNull([
                    'engagementId' => $engagement->getId(),
                    'transactionId' => is_null($transaction) ? null : $transaction->getId(),
                    'type' => $conversionType,
                    'status' => 'pending',
                    'dateCreated' => $created
                ]));
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $conversions;
    }
}
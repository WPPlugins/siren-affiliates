<?php

namespace Siren\Opportunities\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Services\OccurredAtContext;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Events\OpportunityCreated;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;

class OpportunityCreateOrUpdateService
{

    protected EventStrategy $eventStrategy;
    protected MappingDatastore $mappingDatastore;
    protected OpportunityDatastore $opportunityDatastore;
    protected LoggerStrategy $logger;
    protected DateFormatterService $dateFormatterService;

    public function __construct(
        EventStrategy                    $eventStrategy,
        MappingDatastore                 $mappingDatastore,
        OpportunityDatastore             $opportunityDatastore,
        LoggerStrategy                   $logger,
        DateFormatterService $dateFormatterService
    )
    {
        $this->dateFormatterService = $dateFormatterService;
        $this->logger = $logger;
        $this->mappingDatastore = $mappingDatastore;
        $this->eventStrategy = $eventStrategy;
        $this->opportunityDatastore = $opportunityDatastore;
    }

    /**
     * Get the opportunity using the provided information.
     *
     * @param int|null $assumedOpportunityId
     * @return Opportunity|null
     */
    public function getOpportunity(?int $assumedOpportunityId = null): ?Opportunity
    {
        try {
            $opportunity = null;

            // Validate that the ID exists.
            if($assumedOpportunityId) {
                /** @var Opportunity $opportunity */
                $opportunity = $this->opportunityDatastore->find($assumedOpportunityId);
            }

        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return $opportunity;
    }

    /**
     * Creates an opportunity if one does not exist, otherwise updates the existing one.
     *
     * A new opportunity is announced with {@see OpportunityCreated}, after
     * it is written. Updating an existing one announces nothing here.
     *
     * @param int|null $assumedOpportunityId
     * @return Opportunity
     */
    public function createOrUpdateOpportunity(?int $assumedOpportunityId = null): Opportunity
    {
        try {
            $triggeredDate = OccurredAtContext::recordNow();
            $opportunity = null;

            if($assumedOpportunityId) {
                $opportunity = $this->getOpportunity($assumedOpportunityId);
            }

            // Only trigger active opportunities.
            if ($opportunity && $opportunity->getStatus() === 'active') {
                $this->opportunityDatastore->update($opportunity->getId(), [
                    'lastTriggered' => $this->dateFormatterService->getDateStringOrNull($triggeredDate)
                ]);
                $opportunity = $this->opportunityDatastore->find($opportunity->getId());
            } else {
                /** @var Opportunity $opportunity */
                $opportunity = $this->opportunityDatastore->create([
                    'status' => 'active',
                    'lastTriggered' => $this->dateFormatterService->getDateStringOrNull($triggeredDate)
                ]);
                $this->eventStrategy->broadcast(new OpportunityCreated($opportunity));
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw $e;
        }

        return $opportunity;
    }
}
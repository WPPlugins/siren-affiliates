<?php


namespace Siren\Opportunities\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Events\OpportunityInvalidated;
use Siren\Opportunities\Core\Models\Opportunity;

class OpportunityInvalidationService
{
    protected LoggerStrategy $loggerStrategy;
    protected OpportunityDatastore $opportunities;
    protected EventStrategy $event;

    public function __construct(LoggerStrategy $loggerStrategy, OpportunityDatastore $datastore, EventStrategy $event)
    {
        $this->event = $event;
        $this->loggerStrategy = $loggerStrategy;
        $this->opportunities = $datastore;
    }

    /**
     * Marks an opportunity as invalid by updating its status in the datastore and broadcasting an invalidation event.
     *
     * @param Opportunity $opportunity The opportunity to invalidate.
     * @return void
     */
    public function invalidateOpportunity(Opportunity $opportunity): void
    {
        try {
            $this->opportunities->update($opportunity->getId(), [
                'status' => 'invalid'
            ]);

            $this->event->broadcast(new OpportunityInvalidated($opportunity));
        } catch (DatastoreErrorException $e) {
            $this->loggerStrategy->logException($e);
        }
    }
}
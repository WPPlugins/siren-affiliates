<?php

namespace Siren\Engagements\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Opportunities\Core\Events\OpportunityInvalidated;

class InvalidateOpportunityEngagements implements CanHandle
{
    protected EngagementDatastore $engagements;
    protected LoggerStrategy $logger;

    public function __construct(EngagementDatastore $engagements, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->engagements = $engagements;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if(!$event instanceof OpportunityInvalidated){
            return;
        }

        try {
            $engagements = $this->engagements->getEngagementsForOpportunity($event->getOpportunity()->getId());

            foreach($engagements as $engagement){
                $this->engagements->update($engagement->getId(), [
                    'status' => 'cancelled'
                ]);
            }

        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
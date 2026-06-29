<?php

namespace Siren\Opportunities\Core\Listeners;

use Siren\Vendor\PHPNomad\Auth\Events\UserLoggedIn;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Services\OpportunityMergerService;

/**
 * @extends CanHandle<UserLoggedIn>
 */
class ResolveOpportunitiesOnLogin implements CanHandle
{
    protected MappingDatastore $mappingDatastore;
    protected LoggerStrategy $logger;
    protected OpportunityMergerService $opportunityMergerService;
    protected OpportunityLocatorService $locatorService;
    protected OpportunityDatastore $datastore;
    protected OpportunityFromCookie $opportunityFromCookie;

    public function __construct(
        MappingDatastore           $mappingDatastore,
        LoggerStrategy             $loggerStrategy,
        OpportunityMergerService   $opportunityMergerService,
        OpportunityLocatorService  $opportunityLocatorService,
        OpportunityDatastore       $datastore,
        OpportunityFromCookie      $opportunityFromCookie
    )
    {
        $this->opportunityFromCookie = $opportunityFromCookie;
        $this->datastore = $datastore;
        $this->locatorService = $opportunityLocatorService;
        $this->opportunityMergerService = $opportunityMergerService;
        $this->logger = $loggerStrategy;
        $this->mappingDatastore = $mappingDatastore;
    }

    protected function getMergingOpportunity(): ?Opportunity
    {
        return $this->locatorService->locateUsing(OpportunityFromCookie::getId());
    }

    /**
     * @return Opportunity
     */
    protected function getUserBoundOpportunity(string $externalId): ?Opportunity
    {
        try {
            $opportunityId = $this->mappingDatastore
                ->getByExternalId($externalId, 'user', 'opportunity')
                ->getLocalId();

            /** @var Opportunity $opportunity */
            $opportunity = $this->datastore->find($opportunityId);

            return $opportunity;
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }

    protected function getBoundUserId(int $opportunityId): ?string
    {
        try {
            $boundUserId = $this->mappingDatastore->getByLocalId($opportunityId, 'opportunity', 'user');
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        return $boundUserId->getExternalId();
    }

    /**
     * @param UserLoggedIn $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $mergingOpportunity = $this->getMergingOpportunity();
        if (!$mergingOpportunity) {
            return;
        }

        $boundOpportunity = $this->getUserBoundOpportunity($event->getUser()->getId());
        if (!$boundOpportunity || $boundOpportunity->getId() === $mergingOpportunity->getId()) {
            return;
        }

        // By default, set the cookie to the current user opportunity.
        // This covers the case where the opportunity from the cookie is bound to a different user, in which case this
        // will ensure that the cookie is overwritten with the opportunity that's bound to the current user.
        $cookie = $boundOpportunity->getId();
        $mergingOpportunityUserId = $this->getBoundUserId($mergingOpportunity->getId());

        // If the opportunity from the cookie is not bound to any user, merge them.
        // Or if the opportunity from the cookie is bound to the same user as the current opportunity, merge them.
        if (!$mergingOpportunityUserId || $mergingOpportunityUserId === $event->getUser()->getId()) {
            $cookie = $this->opportunityMergerService->mergeOpportunities($boundOpportunity, $mergingOpportunity)->getId();
        }

        // Update the cookie to use the correct opportunity ID.
        $this->opportunityFromCookie->setOpportunityId($cookie);
    }
}
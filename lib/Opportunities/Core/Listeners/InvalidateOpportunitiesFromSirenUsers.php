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
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Services\OpportunityInvalidationService;
use Siren\Roles\Strategies\SirenUserValidationStrategy;

/**
 * Sets a staff member's own opportunity `invalid` when they sign in, so an
 * order an administrator or a Siren staff role places to test the checkout
 * credits nobody. The collaborator role alone is not staff: the sale rules
 * judge a collaborator's own order instead
 * (docs/architecture/enrollers-own-purchases.md, section 4).
 *
 * @extends CanHandle<UserLoggedIn>
 */
class InvalidateOpportunitiesFromSirenUsers implements CanHandle
{
    protected SirenUserValidationStrategy $userValidationStrategy;
    protected MappingDatastore $mappings;
    protected OpportunityDatastore $opportunities;
    protected LoggerStrategy $loggerStrategy;
    protected OpportunityInvalidationService $invalidator;

    public function __construct(OpportunityInvalidationService $invalidator, LoggerStrategy $loggerStrategy, SirenUserValidationStrategy $userValidationStrategy, OpportunityDatastore $datastore, MappingDatastore $mappingDatastore)
    {
        $this->invalidator = $invalidator;
        $this->loggerStrategy = $loggerStrategy;
        $this->opportunities = $datastore;
        $this->mappings = $mappingDatastore;
        $this->userValidationStrategy = $userValidationStrategy;
    }

    protected function locateOpportunity(int $userId): ?Opportunity
    {
        try {
            $opportunityMapping = $this->mappings->getByExternalId($userId, 'user', 'opportunity');

            /** @var Opportunity $opportunity */
            $opportunity = $this->opportunities->find($opportunityMapping->getLocalId());

            return $opportunity;
        } catch (RecordNotFoundException $exception) {
        } catch (DatastoreErrorException $exception) {
            $this->loggerStrategy->logException($exception);
        }

        return null;
    }

    protected function invalidateOpportunities(int $userId)
    {
        $opportunity = $this->locateOpportunity($userId);

        if ($opportunity !== null) {
            $this->invalidator->invalidateOpportunity($opportunity);
        }
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof UserLoggedIn) {
            return;
        }

        // A WordPress user's id is a whole number. Anything else names no
        // account this site maps an opportunity to.
        $userId = filter_var($event->getUser()->getId(), FILTER_VALIDATE_INT);

        if ($userId !== false && $this->userValidationStrategy->isSirenStaff($userId)) {
            $this->invalidateOpportunities($userId);
        }
    }
}
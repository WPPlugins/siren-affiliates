<?php
namespace Siren\Opportunities\Core\TriggerStrategies;


use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Framework\Events\SiteVisited;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Interfaces\OpportunityTriggerStrategy;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;

class SiteVisit implements OpportunityTriggerStrategy
{
    protected OpportunityFromCookie $cookieService;
    protected OpportunityLocatorService $opportunityLocatorService;
    protected VisitorOpportunity $visitorLocators;
    protected OpportunityCreateOrUpdateService $opportunityService;
    protected MappingDatastore $mappingDatastore;
    protected LoggerStrategy $logger;

    public function __construct(
        InstanceProvider $instanceProvider
    )
    {
        $this->cookieService = $instanceProvider->get(OpportunityFromCookie::class);
        $this->opportunityLocatorService = $instanceProvider->get(OpportunityLocatorService::class);
        $this->visitorLocators = $instanceProvider->get(VisitorOpportunity::class);
        $this->opportunityService = $instanceProvider->get(OpportunityCreateOrUpdateService::class);
        $this->mappingDatastore = $instanceProvider->get(MappingDatastore::class);
        $this->logger = $instanceProvider->get(LoggerStrategy::class);
    }

    /** @inheritDoc */
    public function maybeCreateOrUpdateOpportunity(Event $event): ?Opportunity
    {
        if (!$event instanceof SiteVisited) {
            return null;
        }

        $opportunity = $this->createOrUpdateOpportunity($event->getInteractorId());
        $this->cookieService->setOpportunityId($opportunity->getId());

        return $opportunity;
    }

    /** @inheritDoc */
    public function getTriggeringEvents(): array
    {
        return [SiteVisited::class];
    }

    /**
     * Gets the assumed opportunity from the provided visitor ID.
     *
     * @param int|null $userId
     * @return Opportunity|null
     */
    protected function getAssumedOpportunity(?int $userId): ?Opportunity
    {
        return $this->opportunityLocatorService->locateUsing(...$this->visitorLocators->build($userId));
    }

    /**
     * @param int|null $userId
     * @return Opportunity
     */
    protected function createOrUpdateOpportunity(?int $userId): Opportunity
    {
        $opportunity = $this->getAssumedOpportunity($userId);
        $opportunity = $this->opportunityService->createOrUpdateOpportunity($opportunity ? $opportunity->getId() : null);

        if ($userId) {
            $this->mapVisitorToOpportunity($opportunity->getId(), $userId);
        }

        return $opportunity;
    }

    /**
     * Maps the current site visitor to the provided opportunity ID.
     *
     * This binds these IDs together, making it possible to identify a visitor that has been previously identified
     * by the platform.
     *
     * @param int $opportunityId
     * @param int $userId
     * @return void
     */
    protected function mapVisitorToOpportunity(int $opportunityId, int $userId): void
    {
        try {
            $this->mappingDatastore->create([
                'localId' => $opportunityId,
                'externalId' => $userId,
                'localType' => 'opportunity',
                'externalType' => 'user'
            ]);
        } catch (DuplicateEntryException $e) {
            // Already mapped. Carry on.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    public static function getId(): string
    {
        return 'site_visit';
    }
}
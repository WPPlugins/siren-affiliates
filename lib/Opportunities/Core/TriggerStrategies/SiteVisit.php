<?php
namespace Siren\Opportunities\Core\TriggerStrategies;


use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Framework\Events\SiteVisited;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Services\VisitReferral;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityTriggerStrategy;
use Siren\Opportunities\Core\Interfaces\VisitorOpportunityResolver;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;

/**
 * Records a visit on the visitor's opportunity.
 *
 * A visit opens an opportunity only when something can come of it: the
 * visitor is signed in, so the opportunity is mapped to their account, or the
 * request carries a referral, so an engagement can be raised on it. Any other
 * visit by someone with no live opportunity writes nothing and sets no
 * cookie. Their sale, coupon or lead gets an opportunity when it happens
 * ({@see VisitorOpportunityResolver::resolve()}).
 */
class SiteVisit implements OpportunityTriggerStrategy
{
    protected OpportunityFromCookie $cookieService;
    protected VisitorOpportunityResolver $resolver;
    protected VisitReferral $referral;
    protected VisitorOpportunity $visitorLocators;
    protected OpportunityCreateOrUpdateService $opportunityService;
    protected MappingDatastore $mappingDatastore;
    protected LoggerStrategy $logger;

    public function __construct(
        InstanceProvider $instanceProvider
    )
    {
        $this->cookieService = $instanceProvider->get(OpportunityFromCookie::class);
        $this->resolver = $instanceProvider->get(VisitorOpportunityResolver::class);
        $this->referral = $instanceProvider->get(VisitReferral::class);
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

        if ($opportunity === null) {
            return null;
        }

        $this->cookieService->setOpportunityId($opportunity->getId());

        return $opportunity;
    }

    /** @inheritDoc */
    public function getTriggeringEvents(): array
    {
        return [SiteVisited::class];
    }

    /**
     * Gets the visitor's live opportunity, leaving out one that is missing or expired.
     *
     * @param int|null $userId
     * @return Opportunity|null
     */
    protected function getAssumedOpportunity(?int $userId): ?Opportunity
    {
        return $this->resolver->live(...$this->visitorLocators->build($userId));
    }

    /**
     * @param int|null $userId
     * @return Opportunity|null Null when the visit has nothing to record.
     */
    protected function createOrUpdateOpportunity(?int $userId): ?Opportunity
    {
        $opportunity = $this->getAssumedOpportunity($userId);

        if ($opportunity === null && !$userId && !$this->referral->isReferred()) {
            return null;
        }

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
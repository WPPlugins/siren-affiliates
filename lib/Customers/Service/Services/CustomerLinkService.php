<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Events\CustomerLinkedToCollaborator;
use Siren\Customers\Core\Events\CustomerUnlinkedFromCollaborator;
use Siren\Customers\Core\Models\CustomerCollaborator;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\MappingSetService;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\StoreRecords\Core\Support\Rows;

/**
 * Links customers to collaborators for life, and unlinks them.
 *
 * A customer may be linked to several collaborators, as lifetime bindings
 * already allow. Each link is a row in `customerCollaborators`.
 *
 * While the older mapping rows are still read, each link is also written as
 * the binding of every one of the customer's opportunities to the
 * collaborator, which is what lifetime commissions and the "skip already
 * attributed customers" filter read today. {@see syncLegacy()} puts the
 * bindings back in step after a merge or a split. Those writes run inside
 * {@see LegacyCustomerWrites}, so they aren't copied back.
 */
class CustomerLinkService
{
    /** The external type of a lifetime binding between an opportunity and a collaborator. */
    public const BINDING_TYPE = 'collaborator';

    public function __construct(
        protected CustomerCollaboratorDatastore $links,
        protected CustomerOpportunityDatastore $opportunities,
        protected MappingDatastore $mappings,
        protected MappingSetService $mappingSet,
        protected LegacyCustomerWrites $legacy,
        protected EventStrategy $events
    ) {
    }

    /**
     * The collaborators a customer is linked to, earliest link first.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function linksOf(int $customerId): array
    {
        return array_values(array_unique(array_map(
            static fn(CustomerCollaborator $link): int => $link->getCollaboratorId(),
            Rows::of($this->links->andWhere([['column' => 'customerId', 'operator' => '=', 'value' => $customerId]], null, null, 'dateCreated', 'ASC'), CustomerCollaborator::class)
        )));
    }

    /**
     * @return bool Whether a new link was made.
     * @throws DatastoreErrorException
     */
    public function link(int $customerId, int $collaboratorId, ?int $actorId = null): bool
    {
        if (in_array($collaboratorId, $this->linksOf($customerId), true)) {
            return false;
        }

        try {
            $this->links->create(['customerId' => $customerId, 'collaboratorId' => $collaboratorId]);
        } catch (DuplicateEntryException $e) {
            return false;
        }

        $this->syncLegacy($customerId);
        $this->events->broadcast(new CustomerLinkedToCollaborator($customerId, $collaboratorId, $actorId));

        return true;
    }

    /**
     * @return bool Whether a link was removed.
     * @throws DatastoreErrorException
     */
    public function unlink(int $customerId, int $collaboratorId, ?int $actorId = null): bool
    {
        if (!in_array($collaboratorId, $this->linksOf($customerId), true)) {
            return false;
        }

        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
        $this->links->deleteWhere([
            ['column' => 'customerId', 'operator' => '=', 'value' => $customerId],
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
        ]);

        $this->syncLegacy($customerId);
        $this->events->broadcast(new CustomerUnlinkedFromCollaborator($customerId, $collaboratorId, $actorId));

        return true;
    }

    /**
     * Binds an opportunity of the customer's to each collaborator the
     * customer is linked to, before a sale on it is scored.
     *
     * A customer's links are copied onto their opportunities when the link
     * is made, so an opportunity the customer gains later has none. A sale
     * on such an opportunity, such as a linked customer buying through
     * another collaborator's referral, would then score as if the customer
     * had no link. This adds the missing bindings only. It removes nothing,
     * because the opportunity may carry bindings of its own, and it does
     * nothing for an opportunity another customer holds.
     *
     * @throws DatastoreErrorException
     */
    public function copyLinksOnto(int $customerId, int $opportunityId): void
    {
        $holders = Rows::of($this->opportunities->andWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
        ], 1), CustomerOpportunity::class);

        if ($holders === [] || $holders[0]->getCustomerId() !== $customerId) {
            return;
        }

        $linked = $this->linksOf($customerId);

        if ($linked === []) {
            return;
        }

        $this->legacy->during(function () use ($linked, $opportunityId): void {
            foreach ($linked as $collaboratorId) {
                $this->mappingSet->createIfMissing([
                    'localId' => $opportunityId,
                    'localType' => Opportunity::MAPPING_LOCAL_TYPE,
                    'externalId' => $collaboratorId,
                    'externalType' => self::BINDING_TYPE,
                ]);
            }
        });
    }

    /**
     * Puts the older bindings of the customer's opportunities in step with
     * the customer's links: one binding per opportunity and linked
     * collaborator, and none to anyone else.
     *
     * @throws DatastoreErrorException
     */
    public function syncLegacy(int $customerId): void
    {
        $linked = $this->linksOf($customerId);
        $opportunityIds = array_map(
            static fn(CustomerOpportunity $link): int => $link->getOpportunityId(),
            Rows::of($this->opportunities->andWhere([['column' => 'customerId', 'operator' => '=', 'value' => $customerId]]), CustomerOpportunity::class)
        );

        $this->legacy->during(function () use ($linked, $opportunityIds): void {
            foreach (array_chunk($opportunityIds, 100) as $chunk) {
                $bindings = Rows::of($this->mappings->andWhere([
                    ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
                    ['column' => 'localId', 'operator' => 'IN', 'value' => $chunk],
                    ['column' => 'externalType', 'operator' => '=', 'value' => self::BINDING_TYPE],
                ]), Mapping::class);

                $have = [];

                foreach ($bindings as $binding) {
                    $collaboratorId = (int) $binding->getExternalId();

                    if (!in_array($collaboratorId, $linked, true)) {
                        $this->mappings->delete($binding->getLocalId(), Opportunity::MAPPING_LOCAL_TYPE, $collaboratorId, self::BINDING_TYPE);
                        continue;
                    }

                    $have[$binding->getLocalId() . ':' . $collaboratorId] = true;
                }

                foreach ($chunk as $opportunityId) {
                    foreach ($linked as $collaboratorId) {
                        if (isset($have[$opportunityId . ':' . $collaboratorId])) {
                            continue;
                        }

                        $this->mappingSet->createIfMissing([
                            'localId' => $opportunityId,
                            'localType' => Opportunity::MAPPING_LOCAL_TYPE,
                            'externalId' => $collaboratorId,
                            'externalType' => self::BINDING_TYPE,
                        ]);
                    }
                }
            }
        });
    }
}

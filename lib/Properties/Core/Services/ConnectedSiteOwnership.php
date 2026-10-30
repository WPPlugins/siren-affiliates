<?php

namespace Siren\Properties\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Properties\Core\Datastores\ProgramProperty\Interfaces\ProgramPropertyDatastore;
use Siren\Properties\Core\Datastores\StoreCollaborator\Interfaces\StoreCollaboratorDatastore;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Models\ProgramProperty;
use Siren\Properties\Core\Models\StoreCollaborator;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Answers which records belong to a connected site's Property, its store.
 *
 * A connected site reads and changes only its own store's records:
 *
 *  - Engagements, transactions, conversions and obligations carry the
 *    Property they were recorded on, and belong to the store that recorded
 *    them. An obligation Cloud made for no single store, such as one a
 *    distribution paid, belongs to none.
 *  - A program belongs to every Property it runs on. A program limited to no
 *    Property runs on all of them.
 *  - A collaborator belongs to a store only through an explicit association
 *    ({@see StoreCollaborator}): the store signed them up, the store's
 *    migration brought them, or an organization admin linked them to the
 *    store. Enrollment in a program, even one that runs on every store, never
 *    makes a collaborator a store's own. Only Cloud writes an association,
 *    and a store has no route that does.
 *  - A product's owners and a coupon code's holder are not limited to the
 *    store's own. A store may also name a collaborator enrolled in a program
 *    that runs on its Property ({@see assignableCollaboratorIds()}), since
 *    programs run on Properties and collaborators earn through programs.
 *    Someone the store has already named as an owner or holder stays
 *    readable to it by name. Nobody else in the organization reaches the
 *    store, and neither does a record another store holds while a person
 *    decides whether to merge it. Who earns from a sale is up to the
 *    programs that run on the Property and the collaborator's enrollment in
 *    them, never the association.
 *  - An opportunity belongs to the store when one of its engagements does.
 *  - A payout belongs to the store when it has obligations and every one of
 *    them does. A payout that also pays for another store's sales is not the
 *    store's.
 *
 * Every lookup here reads with the request's Property scope and read
 * restrictions lifted, so the answer never depends on what the caller may
 * already see. Large id lists are read in chunks.
 *
 * @see \Siren\SaaS\Auth\ConnectorRequestRules Where a site's requests are held to this.
 */
class ConnectedSiteOwnership
{
    /** Ids per IN list. */
    protected const CHUNK = 1000;

    /** @var array<int, int[]> Property id => eligible program ids, for this request. */
    protected array $eligiblePrograms = [];

    /**
     * The statuses of an enrolled collaborator that a store may name as an
     * owner or holder. An inactive or rejected collaborator doesn't earn, so
     * they don't count. Taking someone off a program deletes their
     * enrollment, so they no longer count either.
     */
    public const ENROLLED_STATUSES = ['active', 'pending'];

    public function __construct(
        protected PropertyContextProvider $propertyContext,
        protected ProgramDatastore $programs,
        protected ProgramPropertyDatastore $programProperties,
        protected StoreCollaboratorDatastore $storeCollaborators,
        protected EngagementDatastore $engagements,
        protected TransactionDatastore $transactions,
        protected ConversionDatastore $conversions,
        protected ObligationDatastore $obligations,
        protected PayoutDatastore $payouts,
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorAliasesDatastore $aliases,
        protected CollaboratorsProgramsDatastore $enrollments,
        protected MappingDatastore $mappings,
    ) {
    }

    /**
     * Associates a collaborator with a store. Associating them again is not
     * an error, and the first association's source stays.
     *
     * @param string $source One of the {@see StoreCollaborator} SOURCE_* constants.
     * @throws DatastoreErrorException
     */
    public function markCollaborator(int $propertyId, int $collaboratorId, string $source = StoreCollaborator::SOURCE_SIGNUP): void
    {
        if ($propertyId < 1 || $collaboratorId < 1 || !in_array($source, StoreCollaborator::SOURCES, true)) {
            return;
        }

        $this->unrestricted(function () use ($propertyId, $collaboratorId, $source): void {
            if ($this->ownedCollaboratorIds($propertyId, [$collaboratorId]) !== []) {
                return;
            }

            try {
                $this->storeCollaborators->create([
                    'collaboratorId' => $collaboratorId,
                    'propertyId' => $propertyId,
                    'source' => $source,
                ]);
            } catch (DuplicateEntryException $e) {
                // Another request associated them first.
            }
        });
    }

    /**
     * Associates a store's own record with the store, as one that waits to
     * merge into an existing collaborator the person has not yet agreed to
     * join it to. The existing collaborator stays out of the store's reach.
     *
     * A store holds at most one record for each collaborator. When it
     * already holds another, because a second request for the same person
     * got there first, nothing is recorded and the answer is false.
     *
     * @param string $source How the store came to hold the record: its migration, or a sign-up through one of its forms.
     * @return bool Whether this call recorded the hold.
     * @throws DatastoreErrorException
     */
    public function holdForMerge(int $propertyId, int $collaboratorId, int $mergeInto, ?string $email = null, string $source = StoreCollaborator::SOURCE_MIGRATION): bool
    {
        if ($propertyId < 1 || $collaboratorId < 1 || $mergeInto < 1 || $collaboratorId === $mergeInto || !in_array($source, StoreCollaborator::SOURCES, true)) {
            return false;
        }

        return $this->unrestricted(function () use ($propertyId, $collaboratorId, $mergeInto, $email, $source): bool {
            try {
                $this->storeCollaborators->create([
                    'collaboratorId' => $collaboratorId,
                    'propertyId' => $propertyId,
                    'source' => $source,
                    'mergeInto' => $mergeInto,
                    'email' => $email === null ? null : mb_substr(trim($email), 0, 255),
                ]);

                return true;
            } catch (DuplicateEntryException $e) {
                // Recorded by an earlier run, or the store already holds a
                // record for this collaborator.
                return false;
            }
        });
    }

    /**
     * The association of a store's record that waits to merge, or null when
     * the record waits for nothing.
     *
     * @throws DatastoreErrorException
     */
    public function pendingMerge(int $collaboratorId): ?StoreCollaborator
    {
        foreach ($this->storesOf($collaboratorId) as $row) {
            if ($row->getMergeInto() !== null) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The store's record that waits to merge into this collaborator, or null
     * when the store holds none for them.
     *
     * @throws DatastoreErrorException
     */
    public function heldRecordFor(int $propertyId, int $mergeInto): ?int
    {
        if ($propertyId < 1 || $mergeInto < 1) {
            return null;
        }

        $rows = $this->unrestricted(fn (): array => $this->associations([
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ['column' => 'mergeInto', 'operator' => '=', 'value' => $mergeInto],
        ]));

        return $rows === [] ? null : $rows[0]->getCollaboratorId();
    }

    /**
     * Records when Siren asked the person to confirm a held record.
     *
     * @throws DatastoreErrorException
     */
    public function markConfirmationSent(int $heldCollaboratorId, DateTime $sentAt): void
    {
        $held = $this->pendingMerge($heldCollaboratorId);

        if ($held === null) {
            return;
        }

        $this->unrestricted(fn () => $this->storeCollaborators->update($held->getId(), [
            'confirmationSentAt' => $sentAt->format('Y-m-d H:i:s'),
        ]));
    }

    /**
     * Hands a merged record's stores to the collaborator it merged into, as
     * the person agreed, and ends the merged record's associations.
     *
     * @throws DatastoreErrorException
     */
    public function moveAssociations(int $fromCollaboratorId, int $toCollaboratorId): void
    {
        foreach ($this->storesOf($fromCollaboratorId) as $row) {
            $this->markCollaborator($row->getPropertyId(), $toCollaboratorId, $row->getSource());
            $this->unrestricted(fn () => $this->storeCollaborators->delete($row->getId()));
        }
    }

    /**
     * Ends a collaborator's association with a store.
     *
     * @throws DatastoreErrorException
     */
    public function unmarkCollaborator(int $propertyId, int $collaboratorId): void
    {
        $this->unrestricted(function () use ($propertyId, $collaboratorId): void {
            foreach ($this->associations([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
                ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ]) as $row) {
                $this->storeCollaborators->delete($row->getId());
            }
        });
    }

    /**
     * The stores a collaborator belongs to, each with how the association
     * came about.
     *
     * @return StoreCollaborator[]
     * @throws DatastoreErrorException
     */
    public function storesOf(int $collaboratorId): array
    {
        return $this->unrestricted(fn (): array => $this->associations([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
        ]));
    }

    /**
     * The collaborators whose email is this one, whatever store they belong to.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function collaboratorIdsWithEmail(string $email): array
    {
        return $this->unrestricted(function () use ($email): array {
            $ids = [];

            foreach ($this->rows($this->collaborators->andWhere([['column' => 'email', 'operator' => '=', 'value' => $email]])) as $collaborator) {
                if ($collaborator instanceof Collaborator) {
                    $ids[] = $collaborator->getId();
                }
            }

            return $ids;
        });
    }

    /**
     * The collaborators that hold a code, in any namespace.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function collaboratorIdsHoldingCode(string $code): array
    {
        return $this->unrestricted(function () use ($code): array {
            $ids = [];

            foreach ($this->rows($this->aliases->andWhere([['column' => 'code', 'operator' => '=', 'value' => $code]])) as $alias) {
                if ($alias instanceof Alias) {
                    $ids[] = $alias->getCollaboratorId();
                }
            }

            return array_values(array_unique($ids));
        });
    }

    /**
     * The collaborators that hold a code as a coupon code, in any namespace.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function collaboratorIdsHoldingCouponCode(string $code): array
    {
        return $this->unrestricted(function () use ($code): array {
            $ids = [];

            foreach ($this->rows($this->aliases->andWhere([
                ['column' => 'code', 'operator' => '=', 'value' => $code],
                ['column' => 'type', 'operator' => 'LIKE', 'value' => CouponAliasType::TYPE . '%'],
            ])) as $alias) {
                if ($alias instanceof Alias && CouponAliasType::isCoupon($alias->getType())) {
                    $ids[] = $alias->getCollaboratorId();
                }
            }

            return array_values(array_unique($ids));
        });
    }

    /**
     * The programs that run on the Property.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function eligibleProgramIds(int $propertyId): array
    {
        if (isset($this->eligiblePrograms[$propertyId])) {
            return $this->eligiblePrograms[$propertyId];
        }

        return $this->eligiblePrograms[$propertyId] = $this->programIdsRunningOn($propertyId);
    }

    /**
     * The programs that run on the Property, read now. A program limited to
     * no Property runs on every one.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    protected function programIdsRunningOn(int $propertyId): array
    {
        return $this->unrestricted(function () use ($propertyId): array {
            $limitedTo = [];

            foreach ($this->rows($this->programProperties->andWhere([])) as $row) {
                if ($row instanceof ProgramProperty) {
                    $limitedTo[$row->getProgramId()][] = $row->getPropertyId();
                }
            }

            $eligible = [];

            foreach ($this->rows($this->programs->andWhere([])) as $program) {
                if (!$program instanceof Program) {
                    continue;
                }

                $properties = $limitedTo[$program->getId()] ?? null;

                if ($properties === null || in_array($propertyId, $properties, true)) {
                    $eligible[] = $program->getId();
                }
            }

            return $eligible;
        });
    }

    /**
     * @throws DatastoreErrorException
     */
    public function ownsProgram(int $propertyId, int $programId): bool
    {
        return in_array($programId, $this->eligibleProgramIds($propertyId), true);
    }

    /**
     * @throws DatastoreErrorException
     */
    public function ownsCollaborator(int $propertyId, int $collaboratorId): bool
    {
        if ($collaboratorId < 1) {
            return false;
        }

        return $this->ownedCollaboratorIds($propertyId, [$collaboratorId]) === [$collaboratorId];
    }

    /**
     * The collaborators among these that belong to the store.
     *
     * @param int[] $collaboratorIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function ownedCollaboratorIds(int $propertyId, array $collaboratorIds): array
    {
        $collaboratorIds = $this->ids($collaboratorIds);

        if ($collaboratorIds === []) {
            return [];
        }

        return $this->unrestricted(function () use ($propertyId, $collaboratorIds): array {
            $owned = [];

            foreach (array_chunk($collaboratorIds, self::CHUNK) as $chunk) {
                foreach ($this->associations([
                    ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $chunk],
                    ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
                ]) as $row) {
                    $owned[$row->getCollaboratorId()] = true;
                }
            }

            return array_values(array_filter($collaboratorIds, static fn (int $id): bool => isset($owned[$id])));
        });
    }

    /**
     * The collaborators among these that a store may read by name and name as
     * a product's owner or a coupon code's holder, in the order given: its own
     * ({@see ownedCollaboratorIds()}), those enrolled in a program that runs on
     * its Property ({@see enrolledCollaboratorIds()}), and those it already
     * named as an owner or holder ({@see assignedCollaboratorIds()}), so an
     * existing owner or holder stays as they are. A record another store
     * holds while it waits for a person to confirm a merge is never one.
     *
     * @param int[] $collaboratorIds
     * @return int[] In the order given.
     * @throws DatastoreErrorException
     */
    public function assignableCollaboratorIds(int $propertyId, array $collaboratorIds): array
    {
        $collaboratorIds = $this->ids($collaboratorIds);

        if ($collaboratorIds === []) {
            return [];
        }

        $reachable = array_flip([
            ...$this->ownedCollaboratorIds($propertyId, $collaboratorIds),
            ...$this->enrolledCollaboratorIds($propertyId, $collaboratorIds),
            ...array_intersect($collaboratorIds, $this->assignedCollaboratorIds($propertyId)),
        ]);
        $heldElsewhere = array_flip($this->heldElsewhereIds($propertyId, array_keys($reachable)));

        return array_values(array_filter(
            $collaboratorIds,
            static fn (int $id): bool => isset($reachable[$id]) && !isset($heldElsewhere[$id])
        ));
    }

    /**
     * @throws DatastoreErrorException
     */
    public function isAssignable(int $propertyId, int $collaboratorId): bool
    {
        return $collaboratorId > 0 && $this->assignableCollaboratorIds($propertyId, [$collaboratorId]) === [$collaboratorId];
    }

    /**
     * The collaborators a store's lists and searches offer: its own, and
     * those enrolled in a program that runs on its Property. A record another
     * store holds for a merge is left out.
     *
     * @return int[] Ascending.
     * @throws DatastoreErrorException
     */
    public function listableCollaboratorIds(int $propertyId): array
    {
        $ids = array_values(array_unique([
            ...$this->allOwnedCollaboratorIds($propertyId),
            ...$this->enrolledCollaboratorIds($propertyId),
        ]));
        $ids = array_values(array_diff($ids, $this->heldElsewhereIds($propertyId, $ids)));
        sort($ids);

        return $ids;
    }

    /**
     * The collaborators enrolled in a program that runs on the Property
     * ({@see programIdsRunningOn()}), with a status in
     * {@see self::ENROLLED_STATUSES}. A program limited to no Property runs
     * on every one, so its collaborators count for every store. Given ids,
     * only those among them.
     *
     * @param int[]|null $collaboratorIds
     * @return int[] Ascending, or in the order given.
     * @throws DatastoreErrorException
     */
    public function enrolledCollaboratorIds(int $propertyId, ?array $collaboratorIds = null): array
    {
        if ($collaboratorIds !== null) {
            $collaboratorIds = $this->ids($collaboratorIds);

            if ($collaboratorIds === []) {
                return [];
            }
        }

        // Read now rather than from this object's memo, so a program just
        // limited to the Property, or freed of a limit, counts at once.
        $programIds = $this->programIdsRunningOn($propertyId);

        if ($programIds === []) {
            return [];
        }

        return $this->unrestricted(function () use ($programIds, $collaboratorIds): array {
            $enrolled = [];

            foreach (array_chunk($programIds, self::CHUNK) as $programs) {
                foreach ($collaboratorIds === null ? [null] : array_chunk($collaboratorIds, self::CHUNK) as $chunk) {
                    $where = [['column' => 'programId', 'operator' => 'IN', 'value' => $programs]];

                    if ($chunk !== null) {
                        $where[] = ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $chunk];
                    }

                    foreach ($this->rows($this->enrollments->andWhere($where)) as $row) {
                        if ($row instanceof CollaboratorsPrograms) {
                            $enrolled[$row->getCollaboratorId()] = $row->getCollaboratorId();
                        }
                    }
                }
            }

            $counted = [];

            foreach (array_chunk(array_values($enrolled), self::CHUNK) as $chunk) {
                foreach ($this->rows($this->collaborators->andWhere([
                    ['column' => 'id', 'operator' => 'IN', 'value' => $chunk],
                    ['column' => 'status', 'operator' => 'IN', 'value' => self::ENROLLED_STATUSES],
                ])) as $collaborator) {
                    if ($collaborator instanceof Collaborator) {
                        $counted[$collaborator->getId()] = true;
                    }
                }
            }

            if ($collaboratorIds !== null) {
                return array_values(array_filter($collaboratorIds, static fn (int $id): bool => isset($counted[$id])));
            }

            $ids = array_map('intval', array_keys($counted));
            sort($ids);

            return $ids;
        });
    }

    /**
     * The collaborators the store has named as an owner of one of its
     * products or as the holder of a coupon code in its namespace, whether
     * the store or Siren Cloud named them.
     *
     * @return int[] Ascending.
     * @throws DatastoreErrorException
     */
    public function assignedCollaboratorIds(int $propertyId): array
    {
        if ($propertyId < 1) {
            return [];
        }

        return $this->unrestricted(function () use ($propertyId): array {
            $ids = [];
            $productTypes = array_map(
                static fn (string $platform): string => ForwardedBinding::qualify(ProductOwnerService::typeFor($platform), $propertyId),
                array_keys(ConnectedStoreProductCatalog::PLATFORMS)
            );

            foreach ($this->rows($this->mappings->andWhere([
                ['column' => 'externalType', 'operator' => 'IN', 'value' => $productTypes],
                ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnerService::OWNER_LOCAL_TYPE],
            ])) as $mapping) {
                if ($mapping instanceof Mapping) {
                    $ids[$mapping->getLocalId()] = $mapping->getLocalId();
                }
            }

            foreach ($this->rows($this->aliases->andWhere([
                ['column' => 'type', 'operator' => 'LIKE', 'value' => CouponAliasType::TYPE . '%' . ForwardedBinding::PROPERTY_SEPARATOR . $propertyId],
            ])) as $alias) {
                if ($alias instanceof Alias && CouponAliasType::isCoupon($alias->getType()) && CouponAliasType::propertyOf($alias->getType()) === $propertyId) {
                    $ids[$alias->getCollaboratorId()] = $alias->getCollaboratorId();
                }
            }

            $ids = array_values(array_filter($ids, static fn (int $id): bool => $id > 0));
            sort($ids);

            return $ids;
        });
    }

    /**
     * The records other stores hold while they wait for a person to confirm
     * a merge. Given ids, only those among them.
     *
     * @param int[]|null $collaboratorIds
     * @return int[] Ascending.
     * @throws DatastoreErrorException
     */
    public function heldElsewhereIds(int $propertyId, ?array $collaboratorIds = null): array
    {
        $clauses = [
            ['column' => 'mergeInto', 'operator' => '>', 'value' => 0],
            ['column' => 'propertyId', 'operator' => '!=', 'value' => $propertyId],
        ];

        if ($collaboratorIds !== null) {
            $collaboratorIds = $this->ids($collaboratorIds);

            if ($collaboratorIds === []) {
                return [];
            }
        }

        return $this->unrestricted(function () use ($clauses, $collaboratorIds): array {
            $held = [];

            foreach ($collaboratorIds === null ? [null] : array_chunk($collaboratorIds, self::CHUNK) as $chunk) {
                $where = $chunk === null ? $clauses : [...$clauses, ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $chunk]];

                foreach ($this->associations($where) as $row) {
                    $held[$row->getCollaboratorId()] = $row->getCollaboratorId();
                }
            }

            ksort($held);

            return array_values($held);
        });
    }

    /**
     * Every collaborator that belongs to the store.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function allOwnedCollaboratorIds(int $propertyId): array
    {
        return $this->unrestricted(function () use ($propertyId): array {
            $ids = array_map(
                static fn (StoreCollaborator $row): int => $row->getCollaboratorId(),
                $this->associations([['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId]])
            );
            $ids = array_values(array_unique($ids));
            sort($ids);

            return $ids;
        });
    }

    /**
     * The engagements among these that the store recorded.
     *
     * @param int[] $engagementIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function ownedEngagementIds(int $propertyId, array $engagementIds): array
    {
        return $this->stampedIds($this->engagements, $propertyId, $engagementIds);
    }

    /**
     * The transactions among these that the store recorded.
     *
     * @param int[] $transactionIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function ownedTransactionIds(int $propertyId, array $transactionIds): array
    {
        return $this->stampedIds($this->transactions, $propertyId, $transactionIds);
    }

    /**
     * The conversions among these that the store recorded.
     *
     * @param int[] $conversionIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function ownedConversionIds(int $propertyId, array $conversionIds): array
    {
        return $this->stampedIds($this->conversions, $propertyId, $conversionIds);
    }

    /**
     * The obligations among these that the store recorded.
     *
     * @param int[] $obligationIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function ownedObligationIds(int $propertyId, array $obligationIds): array
    {
        return $this->stampedIds($this->obligations, $propertyId, $obligationIds);
    }

    /**
     * The opportunities among these that have an engagement the store recorded.
     *
     * @param int[] $opportunityIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function ownedOpportunityIds(int $propertyId, array $opportunityIds): array
    {
        $opportunityIds = $this->ids($opportunityIds);

        return $this->unrestricted(function () use ($propertyId, $opportunityIds): array {
            $owned = [];

            foreach (array_chunk($opportunityIds, self::CHUNK) as $chunk) {
                foreach ($this->rows($this->engagements->andWhere([
                    ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $chunk],
                    ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
                ])) as $engagement) {
                    if ($engagement instanceof Engagement) {
                        $owned[$engagement->getOpportunityId()] = true;
                    }
                }
            }

            return array_values(array_intersect($opportunityIds, array_keys($owned)));
        });
    }

    /**
     * The opportunities of these collaborators that have an engagement the
     * store recorded.
     *
     * @param int[] $collaboratorIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function ownedOpportunityIdsOfCollaborator(int $propertyId, array $collaboratorIds): array
    {
        $collaboratorIds = $this->ids($collaboratorIds);

        return $this->unrestricted(function () use ($propertyId, $collaboratorIds): array {
            $owned = [];

            foreach (array_chunk($collaboratorIds, self::CHUNK) as $chunk) {
                foreach ($this->rows($this->engagements->andWhere([
                    ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $chunk],
                    ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
                ])) as $engagement) {
                    if ($engagement instanceof Engagement) {
                        $owned[$engagement->getOpportunityId()] = true;
                    }
                }
            }

            return array_map('intval', array_keys($owned));
        });
    }

    /**
     * The payouts among these whose every obligation belongs to the store. A
     * payout with no obligation belongs to no store.
     *
     * @param int[] $payoutIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function ownedPayoutIds(int $propertyId, array $payoutIds): array
    {
        $payoutIds = $this->ids($payoutIds);

        return $this->unrestricted(function () use ($propertyId, $payoutIds): array {
            /** @var array<int, int[]> $obligationsOf payout id => obligation ids */
            $obligationsOf = [];

            foreach (array_chunk($payoutIds, self::CHUNK) as $chunk) {
                foreach ($this->rows($this->obligations->andWhere([['column' => 'payoutId', 'operator' => 'IN', 'value' => $chunk]])) as $obligation) {
                    if ($obligation instanceof Obligation && $obligation->getPayoutId() !== null) {
                        $obligationsOf[$obligation->getPayoutId()][] = $obligation->getId();
                    }
                }
            }

            $ownedObligations = array_flip($this->ownedObligationIds($propertyId, array_merge([], ...array_values($obligationsOf))));

            return array_values(array_filter($payoutIds, static function (int $id) use ($obligationsOf, $ownedObligations): bool {
                if (!isset($obligationsOf[$id])) {
                    return false;
                }

                foreach ($obligationsOf[$id] as $obligationId) {
                    if (!isset($ownedObligations[$obligationId])) {
                        return false;
                    }
                }

                return true;
            }));
        });
    }

    /**
     * The payouts matching one exact column, such as a collaborator or a
     * fulfillment, that belong to the store.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function ownedPayoutIdsWhere(int $propertyId, string $column, int $value): array
    {
        $ids = $this->unrestricted(fn (): array => $this->idsOf($this->rows($this->payouts->andWhere([
            ['column' => $column, 'operator' => '=', 'value' => $value],
        ]))));

        return $this->ownedPayoutIds($propertyId, $ids);
    }

    /**
     * @param array<int, array{column: string, operator: string, value: mixed}> $clauses
     * @return StoreCollaborator[]
     * @throws DatastoreErrorException
     */
    protected function associations(array $clauses): array
    {
        return array_values(array_filter(
            $this->rows($this->storeCollaborators->andWhere($clauses)),
            static fn (mixed $row): bool => $row instanceof StoreCollaborator
        ));
    }

    /**
     * The ids among these whose row carries the Property.
     *
     * @param int[] $ids
     * @return int[]
     * @throws DatastoreErrorException
     */
    protected function stampedIds(EngagementDatastore|TransactionDatastore|ConversionDatastore|ObligationDatastore $datastore, int $propertyId, array $ids): array
    {
        $ids = $this->ids($ids);

        return $this->unrestricted(function () use ($datastore, $propertyId, $ids): array {
            $owned = [];

            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                foreach ($this->idsOf($this->rows($datastore->andWhere([
                    ['column' => 'id', 'operator' => 'IN', 'value' => $chunk],
                    ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
                ]))) as $id) {
                    $owned[$id] = true;
                }
            }

            return array_values(array_filter($ids, static fn (int $id): bool => isset($owned[$id])));
        });
    }

    /**
     * A datastore's rows as plain values, so each can be checked for its
     * model class.
     *
     * @param array<mixed> $rows
     * @return list<mixed>
     */
    protected function rows(array $rows): array
    {
        return array_values($rows);
    }

    /**
     * @param iterable<mixed> $models
     * @return int[]
     */
    protected function idsOf(iterable $models): array
    {
        $ids = [];

        foreach ($models as $model) {
            if ($model instanceof Engagement || $model instanceof Transaction || $model instanceof Obligation || $model instanceof Payout || $model instanceof Conversion) {
                $ids[] = $model->getId();
            }
        }

        return $ids;
    }

    /**
     * Positive whole ids, each once, in the order given.
     *
     * @param array<mixed> $ids
     * @return int[]
     */
    protected function ids(array $ids): array
    {
        $clean = [];

        foreach ($ids as $id) {
            if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                $id = (int) $id;

                if ($id > 0) {
                    $clean[$id] = $id;
                }
            }
        }

        return array_values($clean);
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    protected function unrestricted(callable $work): mixed
    {
        return $this->propertyContext->withUnrestrictedReads($work);
    }
}

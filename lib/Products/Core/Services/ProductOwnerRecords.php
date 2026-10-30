<?php

namespace Siren\Products\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\Products\Core\Datastores\ProductOwner\Interfaces\ProductOwnerDatastore;
use Siren\Products\Core\Models\ProductOwner;

/**
 * The collaborators who earn from a Siren product.
 *
 * Owners belong to the Siren product, never to one store's listing, so
 * linking an owner once covers every store that sells it. A product has at
 * most {@see ProductOwner::MAX_PER_PRODUCT}.
 */
class ProductOwnerRecords
{
    public function __construct(protected ProductOwnerDatastore $owners)
    {
    }

    /**
     * The product's owners, by collaborator id, ascending.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function owners(int $productId): array
    {
        $ids = array_values(array_unique(array_map(
            fn(ProductOwner $owner): int => $owner->getCollaboratorId(),
            $this->rows([['column' => 'productId', 'operator' => '=', 'value' => $productId]])
        )));
        sort($ids);

        return $ids;
    }

    /**
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @return list<ProductOwner>
     * @throws DatastoreErrorException
     */
    protected function rows(array $clauses): array
    {
        return array_values(array_filter($this->owners->andWhere($clauses), fn($owner) => $owner instanceof ProductOwner));
    }

    /**
     * Replaces the product's owners, writing only what changed. Owners taken
     * off are removed before new ones are added, so the product never has
     * more than the cap, even for a moment.
     *
     * @param list<int> $collaboratorIds The new owners.
     * @return array{added: list<int>, removed: list<int>}
     * @throws TooManyProductOwnersException When the list names more than the cap. Nothing is written.
     * @throws DatastoreErrorException
     */
    public function replace(int $productId, array $collaboratorIds): array
    {
        $collaboratorIds = self::ids($collaboratorIds);

        if (count($collaboratorIds) > ProductOwner::MAX_PER_PRODUCT) {
            throw new TooManyProductOwnersException(\esc_html(count($collaboratorIds)));
        }

        $current = $this->owners($productId);
        $added = array_values(array_diff($collaboratorIds, $current));
        $removed = array_values(array_diff($current, $collaboratorIds));

        foreach ($removed as $collaboratorId) {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->owners->deleteWhere([
                ['column' => 'productId', 'operator' => '=', 'value' => $productId],
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ]);
        }

        foreach ($added as $collaboratorId) {
            $this->owners->create(['productId' => $productId, 'collaboratorId' => $collaboratorId]);
        }

        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * Adds owners to the product's own, lowest ids first, until it has the
     * cap. Answers the ones that didn't fit.
     *
     * @param list<int> $collaboratorIds
     * @return list<int> The owners left out.
     * @throws DatastoreErrorException
     */
    public function addUpToCap(int $productId, array $collaboratorIds): array
    {
        $current = $this->owners($productId);
        $wanted = self::ids([...$current, ...$collaboratorIds]);
        sort($wanted);
        $kept = array_slice($wanted, 0, ProductOwner::MAX_PER_PRODUCT);

        foreach (array_diff($kept, $current) as $collaboratorId) {
            $this->owners->create(['productId' => $productId, 'collaboratorId' => $collaboratorId]);
        }

        return array_values(array_diff($wanted, $kept));
    }

    /**
     * Each id once, whole numbers above 0 only.
     *
     * @param array<mixed> $ids
     * @return list<int>
     */
    protected static function ids(array $ids): array
    {
        $kept = [];
        foreach ($ids as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $kept[(int) $id] = (int) $id;
            }
        }

        return array_values($kept);
    }
}

<?php

namespace Siren\Products\Service\Services;

use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastore;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastore;
use Siren\Products\Core\Datastores\ProductMergeSuggestion\Interfaces\ProductMergeSuggestionDatastore;
use Siren\Products\Core\Datastores\ProductOwner\Interfaces\ProductOwnerDatastore;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\Products\Core\Models\ProductOwner;
use Siren\Products\Core\Interfaces\ProductPropertyScope;
use Siren\StoreRecords\Core\Exceptions\RecordNotReachableException;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Reads Siren's products for the Products screen, the product page and the
 * API: a page of products with their store listings and owners, found by
 * store, integration, owner, possible matches or a search, and one product.
 *
 * It reads only Siren's own rows. A member limited to some Properties sees a
 * product only when it has a live listing on one of them, and sees only the
 * listings on those Properties. A product sold nowhere, or only on Property
 * 0, needs org-wide access. Changing a product, which every store that sells
 * it shares, needs every store it is sold at ({@see assertReachesEvery()}).
 *
 * @phpstan-type Filters array{propertyId?: int|null, integration?: string|null, ownerId?: int|null, sold?: bool, hasMatches?: bool, search?: string}
 */
class ProductCatalog
{
    /** The most products one page holds. */
    public const MAX_PER_PAGE = 100;

    public function __construct(
        protected ProductDatastore $products,
        protected ProductIdentityDatastore $identities,
        protected ProductOwnerDatastore $owners,
        protected ProductMergeSuggestionDatastore $suggestions,
        protected CollaboratorDatastore $collaborators,
        protected ProductPropertyScope $properties
    ) {
    }

    /**
     * One page of live products, newest first.
     *
     * @param Filters $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     * @throws DatastoreErrorException
     */
    public function page(array $filters, int $page = 1, int $perPage = 25): array
    {
        $ids = $this->matchingIds($filters);
        $total = count($ids);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $slice = array_slice($ids, ($page - 1) * $perPage, $perPage);

        return ['items' => $this->present($slice), 'total' => $total];
    }

    /**
     * One product, followed through merges to the one that survived, or null.
     *
     * @return array<string, mixed>|null
     * @throws DatastoreErrorException
     */
    public function one(int $productId): ?array
    {
        $product = $this->survivorOf($productId);

        if ($product === null || !$this->reaches($product->getId())) {
            return null;
        }

        $item = $this->present([$product->getId()])[0] ?? null;

        if ($item !== null && $product->getId() !== $productId) {
            $item['mergedFrom'] = $productId;
        }

        return $item;
    }

    /**
     * The product, followed through merges, or null.
     *
     * @throws DatastoreErrorException
     */
    public function survivorOf(int $productId): ?Product
    {
        for ($hop = 0; $hop < 10; $hop++) {
            try {
                $product = $this->products->find($productId);
            } catch (RecordNotFoundException $e) {
                return null;
            }

            if (!$product instanceof Product) {
                return null;
            }

            if ($product->getMergedIntoId() === null) {
                return $product;
            }

            $productId = $product->getMergedIntoId();
        }

        return null;
    }

    /**
     * The Properties the member may reach, or null for org-wide access.
     *
     * @return list<int>|null
     */
    public function accessiblePropertyIds(): ?array
    {
        $accessible = $this->properties->accessiblePropertyIds();

        return $accessible;
    }

    /**
     * Whether the member reaches the product: org-wide access, or a live
     * listing on a Property they may access.
     *
     * @throws DatastoreErrorException
     */
    public function reaches(int $productId): bool
    {
        $accessible = $this->properties->accessiblePropertyIds();

        if ($accessible === null) {
            return true;
        }

        foreach ($this->listingsOf([$productId]) as $identity) {
            if (!$identity->isDeleted() && in_array($identity->getPropertyId(), $accessible, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refuses unless the member reaches every store the product is sold at.
     * A product's name and owners are shared by every store that sells it,
     * so a member limited to some stores changes only products sold at no
     * other store. Org-wide access reaches every product.
     *
     * @throws RecordNotReachableException
     * @throws DatastoreErrorException
     */
    public function assertReachesEvery(int $productId): void
    {
        $accessible = $this->properties->accessiblePropertyIds();

        if ($accessible === null) {
            return;
        }

        foreach ($this->listingsOf([$productId]) as $identity) {
            if (!$identity->isDeleted() && !in_array($identity->getPropertyId(), $accessible, true)) {
                throw new RecordNotReachableException('You can\'t change a product that is also sold on stores you can\'t reach.');
            }
        }
    }

    /**
     * The ids of live products that match, newest first.
     *
     * @param Filters $filters
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function matchingIds(array $filters): array
    {
        $sets = [];
        $listing = [];

        if (($filters['propertyId'] ?? null) !== null) {
            $listing[] = ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => (int) $filters['propertyId']];
        }

        if (($filters['integration'] ?? null) !== null && $filters['integration'] !== '') {
            $listing[] = ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => (string) $filters['integration']];
        }

        if (!empty($filters['sold'])) {
            $listing[] = ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0];
        }

        $accessible = $this->properties->accessiblePropertyIds();

        if ($accessible !== null) {
            $listing[] = ['column' => Fields::PROPERTY_ID, 'operator' => 'IN', 'value' => $accessible === [] ? [-1] : $accessible];
            $listing[] = ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0];
        }

        if ($listing !== []) {
            $sets[] = $this->productIdsOfListings($listing);
        }

        if (($filters['ownerId'] ?? null) !== null) {
            $sets[] = array_map(
                fn(ProductOwner $owner): int => $owner->getProductId(),
                $this->ownerRows([['column' => 'collaboratorId', 'operator' => '=', 'value' => (int) $filters['ownerId']]])
            );
        }

        if (!empty($filters['hasMatches'])) {
            $sets[] = $this->productIdsWithOpenSuggestions();
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $sets[] = $this->searchIds($search);
        }

        $conditions = [['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => []]];

        if ($sets !== []) {
            $ids = array_values(array_unique(array_shift($sets)));

            foreach ($sets as $set) {
                $ids = array_values(array_intersect($ids, $set));
            }

            if ($ids === []) {
                return [];
            }

            $conditions[] = ['column' => 'id', 'operator' => 'IN', 'value' => $ids];
        }

        $found = [];

        foreach ($this->productRows($conditions, 'DESC') as $product) {
            $found[] = $product->getId();
        }

        return $found;
    }

    /**
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function productIdsOfListings(array $clauses): array
    {
        return array_values(array_unique(array_map(fn(ProductIdentity $identity): int => $identity->getProductId(), $this->listingRows($clauses))));
    }

    /**
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function productIdsWithOpenSuggestions(): array
    {
        $ids = [];

        foreach ($this->suggestionRows([['type' => 'AND', 'clauses' => [['column' => 'state', 'operator' => '=', 'value' => MergeSuggestion::STATE_OPEN]]]]) as $suggestion) {
            $ids[] = $suggestion->getRecordId();
            $ids[] = $suggestion->getOtherRecordId();
        }

        return array_values(array_unique($ids));
    }

    /**
     * Products whose name, or a store's name, SKU or id for them, holds the
     * search.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function searchIds(string $search): array
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $ids = [];

        foreach ($this->productRows([['column' => 'name', 'operator' => 'LIKE', 'value' => $like]]) as $product) {
            $ids[] = $product->getId();
        }

        foreach (['name', 'sku', Fields::PLATFORM_ID] as $column) {
            array_push($ids, ...$this->productIdsOfListings([['column' => $column, 'operator' => 'LIKE', 'value' => $like]]));
        }

        return array_values(array_unique($ids));
    }

    /**
     * Each product with its listings, owners and open suggestion count, in
     * the order given.
     *
     * @param list<int> $productIds
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    public function present(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $products = [];
        foreach ($this->productRows([['column' => 'id', 'operator' => 'IN', 'value' => $productIds]]) as $product) {
            $products[$product->getId()] = $product;
        }

        // A member limited to some Properties sees those Properties'
        // listings only, as the Coupon codes screen shows coupons.
        $accessible = $this->properties->accessiblePropertyIds();
        $listings = [];
        $listingProductIds = [];
        foreach ($this->listingsOf($productIds) as $identity) {
            if ($accessible !== null && !in_array($identity->getPropertyId(), $accessible, true)) {
                continue;
            }

            $listingProductIds[(string) self::listingKey($identity->getPropertyId(), $identity->getIntegration(), $identity->getPlatformId())] = $identity->getProductId();
            $listings[$identity->getProductId()][] = [
                'id' => $identity->getId(),
                'propertyId' => $identity->getPropertyId(),
                'integration' => $identity->getIntegration(),
                'platformId' => $identity->getPlatformId(),
                'name' => $identity->getName(),
                'sku' => $identity->getSku(),
                'removed' => $identity->isDeleted(),
                'lastSeenAt' => $identity->getLastSeenAt()?->format(DATE_ATOM),
                'parentPlatformId' => $identity->getParentPlatformId(),
            ];
        }

        $listingProductIds += $this->parentListingProductIds($listings, $listingProductIds);

        $ownerIds = [];
        foreach ($this->ownerRows([['column' => 'productId', 'operator' => 'IN', 'value' => $productIds]]) as $owner) {
            $ownerIds[$owner->getProductId()][] = $owner->getCollaboratorId();
        }

        $names = $this->collaboratorNames(array_values(array_unique(array_merge([], ...array_values($ownerIds)))));
        $openSuggestions = $this->openSuggestionCounts($productIds);
        $items = [];

        foreach ($productIds as $id) {
            $product = $products[$id] ?? null;

            if ($product === null) {
                continue;
            }

            $owners = $ownerIds[$id] ?? [];
            sort($owners);
            // A variation's Siren product, found through the parent its
            // store listing names.
            $parentId = null;
            foreach ($listings[$id] ?? [] as $listing) {
                $key = self::listingKey($listing['propertyId'], $listing['integration'], $listing['parentPlatformId']);
                $parentId = $key === null ? null : ($listingProductIds[$key] ?? null);

                if ($parentId !== null && $parentId !== $id) {
                    break;
                }

                $parentId = null;
            }

            $items[] = [
                'id' => $id,
                'name' => $product->getName(),
                'mergedIntoId' => $product->getMergedIntoId(),
                'parentId' => $parentId,
                'listings' => $listings[$id] ?? [],
                'owners' => array_map(fn(int $ownerId) => ['id' => $ownerId, 'name' => $names[$ownerId] ?? ''], $owners),
                'openSuggestions' => $openSuggestions[$id] ?? 0,
                'dateCreated' => $product->getCreatedDate()->format(DATE_ATOM),
            ];
        }

        return $items;
    }

    /**
     * The Siren product of each parent listing the page's variations name
     * that is not on the page itself, by listing key.
     *
     * @param array<int, list<array<string, mixed>>> $listings The page's listings, by product.
     * @param array<string, int> $known The page's own listings' products, by listing key.
     * @return array<string, int>
     * @throws DatastoreErrorException
     */
    protected function parentListingProductIds(array $listings, array $known): array
    {
        $wanted = [];

        foreach (array_merge([], ...array_values($listings)) as $listing) {
            $key = self::listingKey($listing['propertyId'], $listing['integration'], $listing['parentPlatformId'] ?? null);

            if ($key !== null && !isset($known[$key])) {
                $wanted[$key] = [(int) $listing['propertyId'], (string) $listing['integration'], (string) $listing['parentPlatformId']];
            }
        }

        $found = [];

        foreach ($wanted as $key => [$propertyId, $integration, $platformId]) {
            $parent = $this->listingRows([
                ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $propertyId],
                ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $integration],
                ['column' => Fields::PLATFORM_ID, 'operator' => '=', 'value' => $platformId],
            ])[0] ?? null;

            if ($parent !== null) {
                $found[$key] = $parent->getProductId();
            }
        }

        return $found;
    }

    /**
     * One store listing's key: its Property, integration and store id.
     *
     * @param mixed $propertyId
     * @param mixed $integration
     * @param mixed $platformId
     */
    protected static function listingKey($propertyId, $integration, $platformId): ?string
    {
        if ($platformId === null || $platformId === '') {
            return null;
        }

        return (int) $propertyId . ':' . (string) $integration . ':' . (string) $platformId;
    }

    /**
     * @param list<int> $productIds
     * @return list<ProductIdentity>
     * @throws DatastoreErrorException
     */
    protected function listingsOf(array $productIds): array
    {
        return $productIds === [] ? [] : $this->listingRows([['column' => 'productId', 'operator' => 'IN', 'value' => $productIds]]);
    }

    /**
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @return list<ProductIdentity>
     * @throws DatastoreErrorException
     */
    protected function listingRows(array $clauses): array
    {
        return array_values(array_filter($this->identities->andWhere($clauses, null, null, 'id', 'ASC'), fn($row) => $row instanceof ProductIdentity));
    }

    /**
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @return list<Product>
     * @throws DatastoreErrorException
     */
    protected function productRows(array $clauses, string $order = 'ASC'): array
    {
        return array_values(array_filter($this->products->andWhere($clauses, null, null, 'id', $order), fn($row) => $row instanceof Product));
    }

    /**
     * @param list<array{type: string, clauses: list<array{column: string, operator: string, value: mixed}>}> $groups
     * @return list<MergeSuggestion>
     * @throws DatastoreErrorException
     */
    protected function suggestionRows(array $groups): array
    {
        return array_values(array_filter($this->suggestions->where($groups), fn($row) => $row instanceof MergeSuggestion));
    }

    /**
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @return list<ProductOwner>
     * @throws DatastoreErrorException
     */
    protected function ownerRows(array $clauses): array
    {
        return array_values(array_filter($this->owners->andWhere($clauses), fn($row) => $row instanceof ProductOwner));
    }

    /**
     * @param list<int> $productIds
     * @return array<int, int>
     * @throws DatastoreErrorException
     */
    protected function openSuggestionCounts(array $productIds): array
    {
        $counts = [];

        foreach ($this->suggestionRows([
            ['type' => 'AND', 'clauses' => [['column' => 'state', 'operator' => '=', 'value' => MergeSuggestion::STATE_OPEN]]],
            ['type' => 'OR', 'clauses' => [
                ['column' => 'recordId', 'operator' => 'IN', 'value' => $productIds],
                ['column' => 'otherRecordId', 'operator' => 'IN', 'value' => $productIds],
            ]],
        ]) as $suggestion) {
            foreach ([$suggestion->getRecordId(), $suggestion->getOtherRecordId()] as $id) {
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     * @throws DatastoreErrorException
     */
    protected function collaboratorNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach ($this->collaborators->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => $ids]]) as $collaborator) {
            if ($collaborator instanceof Collaborator) {
                $names += self::nameOf($collaborator);
            }
        }

        return $names;
    }

    /**
     * @return array<int, string>
     */
    protected static function nameOf(Collaborator $collaborator): array
    {
        return [$collaborator->getId() => CollaboratorDisplayName::forMerchant($collaborator)];
    }
}

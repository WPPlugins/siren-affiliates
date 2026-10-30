<?php

namespace Siren\Products\Core\Kinds;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Extensions\Core\Enums\Features;
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastore;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastore;
use Siren\Products\Core\Datastores\ProductMergeSuggestion\Interfaces\ProductMergeSuggestionDatastore;
use Siren\Products\Core\Datastores\ProductOwner\Interfaces\ProductOwnerDatastore;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastore;
use Siren\Products\Core\Events\ProductIdentitySplit;
use Siren\Products\Core\Events\ProductsMerged;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\Products\Core\Models\ProductOwner;
use Siren\Products\Core\Models\TransactionDetailProduct;
use Siren\Products\Core\Services\ProductOwnerRecords;
use Siren\Products\Core\Support\ProductNameKey;
use Siren\StoreRecords\Core\Abstracts\AbstractStoreRecordKind;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\StoreRecords\Core\Models\MatchCandidate;
use Siren\StoreRecords\Core\Models\MergeAnswers;
use Siren\StoreRecords\Core\Models\MergeConflict;
use Siren\StoreRecords\Core\Models\MergeResult;
use Siren\StoreRecords\Core\Models\SplitResult;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Products as a kind of store record: what the shared suggestion and merge
 * services need to know about them.
 *
 * - **Identities** are each store's listing of the product. Siren's product
 *   service writes them ({@see \Siren\Products\Core\Services\ProductRecordService}),
 *   and never joins a listing to a product by its name or SKU.
 * - **The match signals** are the same SKU, which is strong, and the same
 *   name, which is weak, on products sold on different stores. Two listings
 *   on one store stay separate products on purpose, such as a course and its
 *   bundle, so a product that shares a store with this one is never
 *   suggested.
 * - **A merge** asks what happens to the owners when the merged products
 *   have owners the survivor doesn't: everyone owns the survivor
 *   ("combine"), offered only while that stays within the cap, or the
 *   survivor keeps its own ("survivor"). The sale links move, and a sale line
 *   that linked two of the products keeps one link. The merchant may also
 *   give the survivor any name, under the `name` answer.
 * - **A split** makes a product named after the listing, with a copy of the
 *   current owners, so nobody stops earning without being asked, and the
 *   sale lines sold through that listing.
 */
class ProductRecordKind extends AbstractStoreRecordKind
{
    public const KIND = 'product';

    /** The strong signal: the same SKU at another store. */
    public const SIGNAL_SAME_SKU = 'same_sku';
    public const STRENGTH_SAME_SKU = 20;

    /** The weak signal: the same name at another store. */
    public const SIGNAL_SAME_NAME = 'same_name';
    public const STRENGTH_SAME_NAME = 10;

    /** The merge question about owners. */
    public const CONFLICT_OWNERS = 'owners';

    /** Everyone who owns any of the products owns the survivor. */
    public const OWNERS_COMBINE = 'combine';

    /** The survivor keeps its own owners, and the others are unlinked. */
    public const OWNERS_SURVIVOR = 'survivor';

    /** The answer that names the survivor. Any name may be given. */
    public const ANSWER_NAME = 'name';

    /** The most rows one suggestion lookup reads. */
    protected const MAX_LOOKUP = 200;

    /**
     * The owners each survivor had before the merge running now, and the
     * owners of all its products, so the merge's announcement can say who
     * was linked and unlinked.
     *
     * @var array<int, array{survivor: list<int>, all: list<int>}>
     */
    protected array $ownersBefore = [];

    public function __construct(
        protected ProductDatastore $products,
        protected ProductIdentityDatastore $identities,
        protected ProductMergeSuggestionDatastore $suggestions,
        protected ProductOwnerDatastore $ownerRows,
        protected ProductOwnerRecords $owners,
        protected TransactionDetailProductDatastore $saleLinks
    ) {
    }

    public static function getKind(): string
    {
        return self::KIND;
    }

    public static function getFeature(): string
    {
        return Features::Products;
    }

    public function getRecordIdColumn(): string
    {
        return 'productId';
    }

    public function getRecords(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey
    {
        return $this->products;
    }

    public function getIdentities(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey
    {
        return $this->identities;
    }

    public function getSuggestions(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey
    {
        return $this->suggestions;
    }

    /** @inheritDoc */
    public function getMatchColumns(): array
    {
        return ProductIdentity::MATCH_COLUMNS;
    }

    /** @inheritDoc */
    public function identityValues(StoreFact $fact): array
    {
        $values = [];
        $name = $fact->getValue('name');
        $sku = $fact->getValue('sku');

        if ($name !== null) {
            $values['name'] = $name;
            $values['nameKey'] = ProductNameKey::of($name);
        }

        if ($sku !== null) {
            $values['sku'] = $sku;
        }

        return $values;
    }

    /** @inheritDoc */
    public function recordValues(StoreFact $fact, bool $isNew): array
    {
        $name = $fact->getValue('name');

        if ($name !== null) {
            return ['name' => mb_substr($name, 0, Product::NAME_LENGTH, 'UTF-8')];
        }

        return $isNew ? ['name' => 'Product #' . ($fact->getPlatformId() ?? '')] : [];
    }

    /** @inheritDoc */
    public function findMatchCandidates(StoreRecord $record): array
    {
        if (!$record instanceof Product || $record->isMerged()) {
            return [];
        }

        $own = $this->identitiesOf([$record->getId()]);
        $stores = [];
        $skus = [];
        $nameKeys = [];
        $names = [];

        foreach ($own as $identity) {
            $stores[self::storeKey($identity)] = true;

            if ($identity->getSku() !== '') {
                $skus[mb_strtolower($identity->getSku())] = $identity->getSku();
            }

            if ($identity->getNameKey() !== '') {
                $nameKeys[$identity->getNameKey()] = true;
                $names[$identity->getName()] = true;
            }
        }

        if (!self::isPlaceholder($record->getName())) {
            $key = ProductNameKey::of($record->getName());

            if ($key !== '') {
                $nameKeys[$key] = true;
                $names[$record->getName()] = true;
            }
        }

        if ($skus === [] && $nameKeys === []) {
            return [];
        }

        /** @var array<int, MatchCandidate> $best */
        $best = [];
        $offer = function (int $productId, string $signal, int $strength) use (&$best, $record): void {
            if ($productId === $record->getId()) {
                return;
            }

            if (!isset($best[$productId]) || $best[$productId]->strength < $strength) {
                $best[$productId] = new MatchCandidate($productId, $signal, $strength);
            }
        };

        if ($skus !== []) {
            foreach ($this->identitiesWhere('sku', array_values($skus), $record->getId()) as $other) {
                if (isset($skus[mb_strtolower($other->getSku())])) {
                    $offer($other->getProductId(), self::SIGNAL_SAME_SKU, self::STRENGTH_SAME_SKU);
                }
            }
        }

        if ($nameKeys !== []) {
            foreach ($this->identitiesWhere('nameKey', array_map('strval', array_keys($nameKeys)), $record->getId()) as $other) {
                $offer($other->getProductId(), self::SIGNAL_SAME_NAME, self::STRENGTH_SAME_NAME);
            }

            // A product's own name counts too, such as one added by hand.
            foreach ($this->productsNamed(array_map('strval', array_keys($names)), $record->getId()) as $other) {
                if (!self::isPlaceholder($other->getName()) && isset($nameKeys[ProductNameKey::of($other->getName())])) {
                    $offer($other->getId(), self::SIGNAL_SAME_NAME, self::STRENGTH_SAME_NAME);
                }
            }
        }

        if ($best === []) {
            return [];
        }

        // Products merged away, and products sold on one of this product's
        // stores, are never suggested.
        $live = [];
        foreach (Rows::of($this->products->andWhere([
            ['column' => 'id', 'operator' => 'IN', 'value' => array_keys($best)],
            ['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => null],
        ]), Product::class) as $product) {
            $live[$product->getId()] = true;
        }

        foreach ($this->identitiesOf(array_keys($best)) as $identity) {
            if (isset($stores[self::storeKey($identity)])) {
                unset($live[$identity->getProductId()]);
            }
        }

        return array_values(array_filter($best, fn (MatchCandidate $candidate) => isset($live[$candidate->recordId])));
    }

    /** @inheritDoc */
    public function mergeConflicts(StoreRecord $survivor, array $merged): array
    {
        $kept = $this->owners->owners($survivor->getId());
        $all = $this->ownersOf([$survivor, ...$merged]);

        if (count($all) === count($kept)) {
            return [];
        }

        $options = count($all) <= ProductOwner::MAX_PER_PRODUCT
            ? [self::OWNERS_COMBINE, self::OWNERS_SURVIVOR]
            : [self::OWNERS_SURVIVOR];

        return [new MergeConflict(self::CONFLICT_OWNERS, $options)];
    }

    /** @inheritDoc */
    public function moveForMerge(StoreRecord $survivor, array $merged, MergeAnswers $answers): void
    {
        $survivorId = $survivor->getId();
        $mergedIds = array_map(fn (StoreRecord $product) => $product->getId(), $merged);
        $before = $this->owners->owners($survivorId);
        $all = $this->ownersOf([$survivor, ...$merged], $before);
        $this->ownersBefore[$survivorId] = ['survivor' => $before, 'all' => $all];

        if ($answers->get(self::CONFLICT_OWNERS) === self::OWNERS_COMBINE) {
            $this->owners->replace($survivorId, $all);
        }

        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
        $this->ownerRows->deleteWhere([['column' => 'productId', 'operator' => 'IN', 'value' => $mergedIds]]);

        $this->moveSaleLinks($survivorId, $mergedIds);

        $name = $answers->get(self::ANSWER_NAME);
        if (is_string($name) && trim($name) !== '' && $survivor instanceof Product && trim($name) !== $survivor->getName()) {
            $this->products->update($survivorId, ['name' => mb_substr(trim($name), 0, Product::NAME_LENGTH, 'UTF-8')]);
        }
    }

    /** @inheritDoc */
    public function splitRecordValues(StoreIdentity $identity, StoreRecord $from): array
    {
        $name = $identity instanceof ProductIdentity ? $identity->getName() : '';

        return ['name' => $name !== '' ? $name : ($from instanceof Product ? $from->getName() : 'Product #' . ($identity->getPlatformId() ?? ''))];
    }

    public function moveForSplit(StoreIdentity $identity, StoreRecord $from, StoreRecord $into): void
    {
        foreach (Rows::of($this->saleLinks->andWhere([['column' => 'productIdentityId', 'operator' => '=', 'value' => $identity->getId()]]), TransactionDetailProduct::class) as $link) {
            $this->saleLinks->update($link->getId(), ['productId' => $into->getId()]);
        }

        $this->owners->replace($into->getId(), $this->owners->owners($from->getId()));
    }

    public function mergedEvent(MergeResult $result): ?Event
    {
        $survivorId = $result->survivor->getId();
        $before = $this->ownersBefore[$survivorId]['survivor'] ?? [];
        $everyone = $this->ownersBefore[$survivorId]['all'] ?? $before;
        unset($this->ownersBefore[$survivorId]);

        $after = $this->owners->owners($survivorId);

        return new ProductsMerged(
            $result,
            array_values(array_diff($after, $before)),
            array_values(array_diff($everyone, $after))
        );
    }

    public function splitEvent(SplitResult $result): ?Event
    {
        return new ProductIdentitySplit($result, $this->owners->owners($result->into->getId()));
    }

    /**
     * Moves the merged products' sale links to the survivor. A sale line that
     * already links the survivor, or two of the merged products, keeps one
     * link.
     *
     * @param list<int> $mergedIds
     * @throws DatastoreErrorException
     */
    protected function moveSaleLinks(int $survivorId, array $mergedIds): void
    {
        $linked = [];
        foreach (Rows::of($this->saleLinks->andWhere([['column' => 'productId', 'operator' => '=', 'value' => $survivorId]]), TransactionDetailProduct::class) as $link) {
            $linked[$link->getTransactionDetailId()] = true;
        }

        foreach (Rows::of($this->saleLinks->andWhere([['column' => 'productId', 'operator' => 'IN', 'value' => $mergedIds]]), TransactionDetailProduct::class) as $link) {
            if (isset($linked[$link->getTransactionDetailId()])) {
                $this->saleLinks->delete($link->getId());

                continue;
            }

            $this->saleLinks->update($link->getId(), ['productId' => $survivorId]);
            $linked[$link->getTransactionDetailId()] = true;
        }
    }

    /**
     * Everyone who owns any of these products, the survivor's first.
     *
     * @param list<StoreRecord> $products
     * @param list<int>|null $firstOwners The first product's owners, when they're known already.
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function ownersOf(array $products, ?array $firstOwners = null): array
    {
        $owners = [];
        foreach ($products as $index => $product) {
            $ids = $index === 0 && $firstOwners !== null ? $firstOwners : $this->owners->owners($product->getId());

            foreach ($ids as $collaboratorId) {
                $owners[$collaboratorId] = $collaboratorId;
            }
        }

        return array_values($owners);
    }

    /**
     * @param list<int> $productIds
     * @return list<ProductIdentity>
     * @throws DatastoreErrorException
     */
    protected function identitiesOf(array $productIds): array
    {
        return Rows::of($this->identities->andWhere([
            ['column' => 'productId', 'operator' => 'IN', 'value' => $productIds],
        ], self::MAX_LOOKUP), ProductIdentity::class);
    }

    /**
     * Other products' listings holding one of these values.
     *
     * @param list<string> $values
     * @return list<ProductIdentity>
     * @throws DatastoreErrorException
     */
    protected function identitiesWhere(string $column, array $values, int $productId): array
    {
        return Rows::of($this->identities->andWhere([
            ['column' => $column, 'operator' => 'IN', 'value' => $values],
            ['column' => 'productId', 'operator' => '!=', 'value' => $productId],
        ], self::MAX_LOOKUP), ProductIdentity::class);
    }

    /**
     * Other products called by one of these names.
     *
     * @param list<string> $names
     * @return list<Product>
     * @throws DatastoreErrorException
     */
    protected function productsNamed(array $names, int $productId): array
    {
        return Rows::of($this->products->andWhere([
            ['column' => 'name', 'operator' => 'IN', 'value' => $names],
            ['column' => 'id', 'operator' => '!=', 'value' => $productId],
            ['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => null],
        ], self::MAX_LOOKUP), Product::class);
    }

    /**
     * Whether a name is the placeholder a product carries until a store names
     * it, which says nothing about what the product is.
     */
    protected static function isPlaceholder(string $name): bool
    {
        return $name === '' || preg_match('/^Product #\S*$/', $name) === 1;
    }

    protected static function storeKey(ProductIdentity $identity): string
    {
        return $identity->getPropertyId() . "\0" . $identity->getIntegration();
    }

    /**
     * The product, or null when it doesn't exist.
     */
    public function product(int $productId): ?Product
    {
        try {
            $product = $this->products->find($productId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $product instanceof Product ? $product : null;
    }
}

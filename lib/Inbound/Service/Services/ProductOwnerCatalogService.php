<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\MappingSetService;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

/**
 * The products a Cloud organization sells through its inbound sources, and
 * who owns each one.
 *
 * Siren has no product catalog for Stripe or Shopify. What it has is every
 * product line it recorded from their orders, each carrying the platform's
 * product id and SKU. The catalog is built from those lines, newest first,
 * plus any product that has owners but has not sold yet, which a merchant
 * adds by its product id.
 *
 * Ownership is the same mapping WordPress writes from a product screen, one
 * row per owner under `{source}_product`. Every read and write goes through
 * the tenant-scoped datastores, so an organization only ever sees and
 * changes its own.
 *
 * @see ProductOwnershipService For how the engine reads ownership.
 */
class ProductOwnerCatalogService
{
    /** How many recorded product lines the catalog reads, newest first. */
    public const RECENT_LINES = 2000;

    /** The most products the catalog lists. */
    public const MAX_PRODUCTS = 500;

    /** The line attribute that holds the platform's product id. */
    protected const PRODUCT_ID_ATTRIBUTE = 'productId';

    /** The line attribute that holds the SKU. */
    protected const SKU_ATTRIBUTE = 'sku';

    /** Platform names a merchant knows, by source slug. */
    protected const LABELS = [
        'stripe' => 'Siren\Vendor\Stripe',
        'shopify' => 'Shopify',
    ];

    public function __construct(
        protected InboundSourceProviderService $sources,
        protected MappingDatastore $mappings,
        protected MappingSetService $mappingSet,
        protected TransactionDetailDatastore $details,
        protected TransactionDetailAttributeDatastore $attributes,
        protected CollaboratorDatastore $collaborators,
        protected ProductOwnershipService $ownership,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The sources a product can be owned under.
     *
     * @return list<array{slug: string, label: string}>
     */
    public function sources(): array
    {
        $slugs = $this->sourceSlugs();
        sort($slugs);

        return array_map(fn(string $slug): array => ['slug' => $slug, 'label' => self::labelFor($slug)], $slugs);
    }

    /**
     * @return string[]
     */
    public function sourceSlugs(): array
    {
        return array_values(array_filter(
            array_map('strval', $this->sources->getSlugs()),
            fn(string $slug): bool => $slug !== ''
        ));
    }

    public static function labelFor(string $slug): string
    {
        return self::LABELS[$slug] ?? ucfirst($slug);
    }

    /**
     * Every product the organization has sold or assigned, owned ones first.
     *
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    public function products(): array
    {
        $products = $this->seenProducts();

        foreach ($this->sourceSlugs() as $slug) {
            /** @var array<int, Mapping> $assigned */
            $assigned = $this->mappings->andWhere([
                ['column' => 'externalType', 'operator' => '=', 'value' => ProductOwnershipService::productType($slug)],
                ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnershipService::OWNER_LOCAL_TYPE],
            ]);

            foreach ($assigned as $mapping) {
                $key = $slug . "\n" . $mapping->getExternalId();
                $products[$key] ??= $this->blank($slug, (string) $mapping->getExternalId());
            }
        }

        $products = $this->withOwners(array_values($products));

        // Owned products first, then the most recently sold.
        usort($products, fn(array $a, array $b): int => [$b['owners'] !== [], $b['lastSeenLineId']] <=> [$a['owners'] !== [], $a['lastSeenLineId']]);

        return array_map(
            function (array $product): array {
                unset($product['lastSeenLineId']);

                return $product;
            },
            array_slice($products, 0, self::MAX_PRODUCTS)
        );
    }

    /**
     * One product, as {@see self::products()} lists it.
     *
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    public function product(string $source, string $productId): array
    {
        $product = $this->seenProducts()[$source . "\n" . $productId] ?? $this->blank($source, $productId);
        $product = $this->withOwners([$product])[0];
        unset($product['lastSeenLineId']);

        return $product;
    }

    /**
     * Replaces a product's owners.
     *
     * @param string $source The source slug.
     * @param string $productId The platform's product id.
     * @param list<int> $collaboratorIds The new owners. Empty removes every owner.
     * @throws DatastoreErrorException
     */
    public function assign(string $source, string $productId, array $collaboratorIds): void
    {
        $type = ProductOwnershipService::productType($source);

        $this->mappingSet->replaceSet(
            [
                ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
                ['column' => 'externalType', 'operator' => '=', 'value' => $type],
                ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnershipService::OWNER_LOCAL_TYPE],
            ],
            array_map(fn(int $collaboratorId): array => [
                'localId' => $collaboratorId,
                'localType' => ProductOwnershipService::OWNER_LOCAL_TYPE,
                'externalId' => $productId,
                'externalType' => $type,
            ], array_values(array_unique($collaboratorIds)))
        );
    }

    /**
     * The products recorded order lines sold, keyed by source and product id.
     *
     * @return array<string, array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function seenProducts(): array
    {
        $productIds = [];

        /** @var array<int, TransactionDetailAttribute> $recent */
        $recent = $this->attributes->where(
            [['type' => 'AND', 'clauses' => [['column' => 'detailKey', 'operator' => '=', 'value' => self::PRODUCT_ID_ATTRIBUTE]]]],
            self::RECENT_LINES,
            null,
            'transactionDetailId',
            'DESC'
        );

        foreach ($recent as $attribute) {
            $value = $attribute->getValue();

            if (is_string($value) && $value !== '') {
                $productIds[$attribute->getTransactionDetailId()] = $value;
            }
        }

        if ($productIds === []) {
            return [];
        }

        $lines = [];

        foreach ($this->details->findMultiple(array_keys($productIds)) as $detail) {
            if ($detail instanceof TransactionDetail) {
                $lines[$detail->getId()] = $detail;
            }
        }

        $skus = [];

        /** @var array<int, TransactionDetailAttribute> $skuAttributes */
        $skuAttributes = $lines === [] ? [] : $this->attributes->andWhere([
            ['column' => 'detailKey', 'operator' => '=', 'value' => self::SKU_ATTRIBUTE],
            ['column' => 'transactionDetailId', 'operator' => 'IN', 'value' => array_keys($lines)],
        ]);

        foreach ($skuAttributes as $attribute) {
            $skus[$attribute->getTransactionDetailId()] = (string) $attribute->getValue();
        }

        $sourceOf = $this->transactionSources(array_values(array_unique(array_map(
            fn(TransactionDetail $line): int => $line->getTransactionId(),
            $lines
        ))));

        $products = [];

        // Newest line first, so the first line seen names the product.
        krsort($lines);

        foreach ($lines as $lineId => $line) {
            $source = $sourceOf[$line->getTransactionId()] ?? null;

            if ($source === null) {
                continue;
            }

            $productId = $productIds[$lineId];
            $key = $source . "\n" . $productId;

            if (!isset($products[$key])) {
                $products[$key] = $this->blank($source, $productId);
                $products[$key]['name'] = $line->getName();
                $products[$key]['lastSeenLineId'] = $lineId;
            }

            $products[$key]['sku'] ??= ($skus[$lineId] ?? '') !== '' ? $skus[$lineId] : null;
            $products[$key]['lines']++;
        }

        return $products;
    }

    /**
     * The inbound source each transaction was recorded from.
     *
     * @param list<int> $transactionIds
     * @return array<int, string> Source slugs by transaction id.
     * @throws DatastoreErrorException
     */
    protected function transactionSources(array $transactionIds): array
    {
        $slugByType = [];

        foreach ($this->sourceSlugs() as $slug) {
            $slugByType[$slug . '_order'] = $slug;
        }

        if ($transactionIds === [] || $slugByType === []) {
            return [];
        }

        $sources = [];

        /** @var array<int, Mapping> $orders */
        $orders = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
            ['column' => 'localId', 'operator' => 'IN', 'value' => $transactionIds],
            ['column' => 'externalType', 'operator' => 'IN', 'value' => array_keys($slugByType)],
        ]);

        foreach ($orders as $mapping) {
            $sources[$mapping->getLocalId()] = $slugByType[$mapping->getExternalType()];
        }

        return $sources;
    }

    /**
     * Adds each product's owners.
     *
     * @param list<array<string, mixed>> $products
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function withOwners(array $products): array
    {
        $ownerIds = [];
        $bySource = [];

        foreach ($products as $product) {
            $bySource[$product['source']][] = $product['productId'];
        }

        $owners = [];

        foreach ($bySource as $source => $productIds) {
            $owners[$source] = $this->ownership->ownersByProduct($source, $productIds);

            foreach ($owners[$source] as $ids) {
                array_push($ownerIds, ...$ids);
            }
        }

        $collaborators = [];

        foreach ($ownerIds === [] ? [] : $this->collaborators->findMultiple(array_values(array_unique($ownerIds))) as $collaborator) {
            if ($collaborator instanceof Collaborator) {
                $collaborators[$collaborator->getId()] = $collaborator;
            }
        }

        foreach ($products as $index => $product) {
            $products[$index]['owners'] = array_values(array_filter(array_map(
                fn(int $id): ?array => isset($collaborators[$id]) ? $this->describeOwner($collaborators[$id]) : null,
                $owners[$product['source']][$product['productId']] ?? []
            )));
        }

        return $products;
    }

    /**
     * @return array{id: int, name: string, email: string|null, status: string|null}
     */
    protected function describeOwner(Collaborator $collaborator): array
    {
        $name = trim((string) $collaborator->getFullName());

        return [
            'id' => $collaborator->getId(),
            'name' => $name !== '' ? $name : (string) ($collaborator->getEmail() ?? ('Collaborator #' . $collaborator->getId())),
            'email' => $collaborator->getEmail(),
            'status' => $collaborator->getStatus(),
        ];
    }

    /**
     * A product with nothing known about it beyond its id.
     *
     * @return array<string, mixed>
     */
    protected function blank(string $source, string $productId): array
    {
        return [
            'source' => $source,
            'sourceLabel' => self::labelFor($source),
            'productId' => $productId,
            'name' => null,
            'sku' => null,
            'lines' => 0,
            'owners' => [],
            'lastSeenLineId' => 0,
        ];
    }
}

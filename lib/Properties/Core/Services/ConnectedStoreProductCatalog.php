<?php

namespace Siren\Properties\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Properties\Core\Datastores\ConnectedStoreProduct\Interfaces\ConnectedStoreProductDatastore;
use Siren\Properties\Core\Models\ConnectedStoreProduct;
use Siren\Mappings\Core\Enums\ProductIdFormat;

/**
 * The products each connected property told Siren Cloud about.
 *
 * A property sends short summaries of its products (see {@see self::summary()}),
 * and Cloud keeps the latest of each, so the Product owners screen can list
 * and search a property's products without asking the property. Every read and
 * write goes through the tenant-scoped datastore, so an organization only
 * ever sees and changes its own properties' rows, and each call names one property.
 * The caller decides which property: the route takes it from the sender's own
 * token, never from the body.
 */
class ConnectedStoreProductCatalog
{
    /**
     * The platforms a property may send products for, by the short name its
     * integration uses as the source of its sales (`wc` for WooCommerce).
     * The name is also the prefix of the platform's product mapping type
     * (`wc_product`). Every commerce integration a connected site runs is
     * here, so each one's owners can be set from Siren Cloud.
     */
    public const PLATFORMS = [
        'wc' => 'WooCommerce',
        'edd' => 'Easy Digital Downloads',
        'nc' => 'North Commerce',
        'llms' => 'LifterLMS',
        'ld' => 'LearnDash',
        'gf' => 'Gravity Forms',
        'medusa' => 'Medusa',
    ];

    /**
     * The shape of a connected platform's product ids, for each platform
     * that does not number its products. Gravity Forms sells through a
     * form's product fields, so its products are named by form and field
     * (`3__5`). Medusa names its products with text, such as
     * `prod_01JC3ZQ8H5V9W2X7Y4Z6A1B3C5`. Every other platform numbers its
     * products ({@see self::PRODUCT_ID_FORMAT}).
     */
    public const PRODUCT_ID_FORMATS = [
        'gf' => ProductIdFormat::FormField,
        'medusa' => ProductIdFormat::Text,
    ];

    /** The shape of a connected platform's product ids unless {@see self::PRODUCT_ID_FORMATS} names another. */
    public const PRODUCT_ID_FORMAT = ProductIdFormat::WholeNumber;

    /**
     * The shape of one connected platform's product ids.
     */
    public static function productIdFormat(string $platform): ProductIdFormat
    {
        return self::PRODUCT_ID_FORMATS[$platform] ?? self::PRODUCT_ID_FORMAT;
    }

    /** The most products one request may carry, and the most one search returns. */
    public const MAX_BATCH = 200;

    /** The longest search read from a catalog. A longer one is cut. */
    public const MAX_SEARCH_LENGTH = 100;

    public function __construct(protected ConnectedStoreProductDatastore $products)
    {
    }

    /**
     * Cleans one product the way a property sent it, or null when it names no
     * usable product id. Text is cut to what the table keeps, a type or status
     * with anything but lowercase letters, digits, `_` and `-` is dropped, and
     * an edit address that is not an http or https address is dropped, because
     * the screen links to it. The id must have the platform's shape
     * ({@see self::productIdFormat()}).
     *
     * @param mixed $wire
     * @param string $platform The platform the product belongs to, such as `wc`.
     * @return array{id: string, parentId: string|null, name: string, sku: string|null, productType: string|null, status: string|null, editUrl: string|null}|null
     */
    public static function summary($wire, string $platform = 'wc'): ?array
    {
        if (!is_array($wire)) {
            return null;
        }

        $id = $wire['id'] ?? null;
        $id = is_int($id) ? (string) $id : $id;

        if (!is_string($id) || strlen($id) > ConnectedStoreProduct::EXTERNAL_ID_MAX_LENGTH || !self::productIdFormat($platform)->accepts($id)) {
            return null;
        }

        $name = self::text($wire['name'] ?? null, ConnectedStoreProduct::NAME_MAX_LENGTH);
        $url = self::text($wire['editUrl'] ?? null, ConnectedStoreProduct::EDIT_URL_MAX_LENGTH);
        $parentId = $wire['parentId'] ?? null;
        $parentId = is_int($parentId) ? (string) $parentId : $parentId;
        $parentId = is_string($parentId) && self::productIdFormat($platform)->accepts($parentId) ? $parentId : null;

        return [
            'id' => $id,
            'parentId' => $parentId === $id ? null : $parentId,
            'name' => $name ?? 'Product #' . $id,
            'sku' => self::text($wire['sku'] ?? null, ConnectedStoreProduct::SKU_MAX_LENGTH),
            'productType' => self::label($wire['type'] ?? null, ConnectedStoreProduct::TYPE_MAX_LENGTH),
            'status' => self::label($wire['status'] ?? null, ConnectedStoreProduct::STATUS_MAX_LENGTH),
            'editUrl' => $url !== null && preg_match('#^https?://\S+$#i', $url) === 1 ? $url : null,
        ];
    }

    /**
     * Stores or updates products, and stamps each with the time Cloud took it.
     *
     * @param list<array{id: string, parentId: string|null, name: string, sku: string|null, productType: string|null, status: string|null, editUrl: string|null}> $summaries As {@see self::summary()} returns them.
     * @return int How many products were stored.
     * @throws DatastoreErrorException
     */
    public function upsert(int $propertyId, string $platform, array $summaries, ?DateTime $now = null): int
    {
        if ($summaries === []) {
            return 0;
        }

        $stamp = ($now ?? new DateTime())->format('Y-m-d H:i:s');
        $existing = $this->findMultiple($propertyId, $platform, array_column($summaries, 'id'));

        foreach ($summaries as $summary) {
            $attributes = [
                'name' => $summary['name'],
                'parentExternalId' => $summary['parentId'] ?? null,
                'sku' => $summary['sku'],
                'productType' => $summary['productType'],
                'status' => $summary['status'],
                'editUrl' => $summary['editUrl'],
                'syncedAt' => $stamp,
            ];
            $row = $existing[$summary['id']] ?? null;

            if ($row === null) {
                try {
                    $this->products->create(['propertyId' => $propertyId, 'platform' => $platform, 'externalId' => $summary['id']] + $attributes);

                    continue;
                } catch (DuplicateEntryException $e) {
                    // Another request stored it first. Update that row.
                    $row = $this->find($propertyId, $platform, $summary['id']);

                    if ($row === null) {
                        throw $e;
                    }
                }
            }

            try {
                $this->products->update($row->getId(), $attributes);
            } catch (RecordNotFoundException $e) {
                // The row is gone, so there is nothing to update.
            }
        }

        return count($summaries);
    }

    /**
     * Forgets products the property no longer has.
     *
     * @param string[] $externalIds
     * @throws DatastoreErrorException
     */
    public function remove(int $propertyId, string $platform, array $externalIds): void
    {
        if ($externalIds === []) {
            return;
        }

        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
        $this->products->deleteWhere([
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ['column' => 'platform', 'operator' => '=', 'value' => $platform],
            ['column' => 'externalId', 'operator' => 'IN', 'value' => array_values($externalIds)],
        ]);
    }

    /**
     * Forgets the property's products that no request has touched since the
     * given time. A full sync ends with this, so a product the property deleted
     * while it could not tell Cloud leaves the catalog.
     *
     * @return int How many products were forgotten.
     * @throws DatastoreErrorException
     */
    public function pruneBefore(int $propertyId, string $platform, DateTime $before): int
    {
        $conditions = [
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ['column' => 'platform', 'operator' => '=', 'value' => $platform],
            ['column' => 'syncedAt', 'operator' => '<', 'value' => $before->format('Y-m-d H:i:s')],
        ];
        $count = $this->products->countAndWhere($conditions);

        if ($count > 0) {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->products->deleteWhere($conditions);
        }

        return $count;
    }

    /**
     * @throws DatastoreErrorException
     */
    public function find(int $propertyId, string $platform, string $externalId): ?ConnectedStoreProduct
    {
        return $this->findMultiple($propertyId, $platform, [$externalId])[$externalId] ?? null;
    }

    /**
     * @param string[] $externalIds
     * @return array<string, ConnectedStoreProduct> By the property's product id.
     * @throws DatastoreErrorException
     */
    public function findMultiple(int $propertyId, string $platform, array $externalIds): array
    {
        if ($externalIds === []) {
            return [];
        }

        $found = [];

        /** @var array<int, mixed> $rows */
        $rows = $this->products->andWhere([
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ['column' => 'platform', 'operator' => '=', 'value' => $platform],
            ['column' => 'externalId', 'operator' => 'IN', 'value' => array_values($externalIds)],
        ]);

        foreach ($rows as $row) {
            if ($row instanceof ConnectedStoreProduct) {
                $found[$row->getExternalId()] = $row;
            }
        }

        return $found;
    }

    /**
     * The property's products, by name, optionally only those whose name, SKU or
     * id contain the search.
     *
     * @return list<ConnectedStoreProduct>
     * @throws DatastoreErrorException
     */
    public function list(int $propertyId, string $platform, string $search = '', int $limit = self::MAX_BATCH): array
    {
        $conditions = [
            ['type' => 'AND', 'clauses' => [
                ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
                ['column' => 'platform', 'operator' => '=', 'value' => $platform],
            ]],
        ];
        $search = mb_substr(trim($search), 0, self::MAX_SEARCH_LENGTH);

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $conditions[] = ['type' => 'OR', 'clauses' => [
                ['column' => 'name', 'operator' => 'LIKE', 'value' => $like],
                ['column' => 'sku', 'operator' => 'LIKE', 'value' => $like],
                ['column' => 'externalId', 'operator' => 'LIKE', 'value' => $like],
            ]];
        }

        /** @var array<int, mixed> $rows */
        $rows = $this->products->where($conditions, max(1, $limit), null, 'name', 'ASC');

        return array_values(array_filter($rows, static fn($row): bool => $row instanceof ConnectedStoreProduct));
    }

    /**
     * Whether the property has told Cloud about any product.
     *
     * @throws DatastoreErrorException
     */
    public function hasProducts(int $propertyId, string $platform): bool
    {
        return $this->products->countAndWhere([
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ['column' => 'platform', 'operator' => '=', 'value' => $platform],
        ]) > 0;
    }

    /**
     * @param mixed $value
     */
    protected static function text($value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /**
     * @param mixed $value
     */
    protected static function label($value, int $max): ?string
    {
        return is_string($value) && preg_match('/^[a-z0-9_-]{1,' . $max . '}$/', $value) === 1 ? $value : null;
    }
}

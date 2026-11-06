<?php

namespace Siren\Products\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastore;
use Siren\Products\Core\Models\TransactionDetailProduct;

/**
 * Links a sale line to the Siren product it sold.
 *
 * A line names its product by the store's id, `externalId`. The listing at
 * the sale's Property, integration and id leads to the product. A listing
 * Siren doesn't know yet is created from the line, with the line's name, so
 * owners and sales work for products the store never announced. Matching
 * happens once, here. Everything after reads the link.
 */
class ProductSaleLinks
{
    /** The line attribute that names a variation's parent product. */
    public const PARENT_ID_KEY = 'parentProductId';

    public function __construct(
        protected ProductRecordService $records,
        protected TransactionDetailProductDatastore $links
    ) {
    }

    /**
     * @param array<string, mixed> $line The line as the sale recorded it.
     * @return TransactionDetailProduct|null The link, or null when the line names no product.
     * @throws DatastoreErrorException
     */
    public function link(int $transactionDetailId, array $line, int $propertyId, string $integration): ?TransactionDetailProduct
    {
        $platformId = self::productIdOf($line);

        if ($platformId === null) {
            return null;
        }

        $attributes = is_array($line['attributes'] ?? null) ? $line['attributes'] : [];
        $sku = is_string($attributes['sku'] ?? null) ? $attributes['sku'] : '';
        $listing = $this->records->ensure($propertyId, $integration, $platformId, (string) ($line['name'] ?? ''), $sku, true, self::parentIdOf($line));

        if ($listing === null) {
            return null;
        }

        try {
            /** @var TransactionDetailProduct $link */
            $link = $this->links->create([
                'transactionDetailId' => $transactionDetailId,
                'productId' => $listing->getProductId(),
                'productIdentityId' => $listing->getId(),
            ]);

            return $link;
        } catch (DuplicateEntryException $e) {
            return null;
        }
    }

    /**
     * The store's id for the parent of the variation the line sold, which the
     * line keeps among its attributes as `parentProductId`, or null when it
     * sold no variation.
     *
     * @param array<string, mixed> $line
     */
    public static function parentIdOf(array $line): ?string
    {
        $attributes = is_array($line['attributes'] ?? null) ? $line['attributes'] : [];
        $id = $attributes[self::PARENT_ID_KEY] ?? null;

        if (is_int($id) || is_float($id)) {
            $id = (string) (int) $id;
        }

        $id = is_string($id) && trim($id) !== '' && trim($id) !== '0' ? trim($id) : null;

        return $id !== null && $id !== self::productIdOf($line) ? $id : null;
    }

    /**
     * The store's id for the line's product: its `externalId`, or the
     * `productId` an inbound line keeps among its attributes.
     *
     * @param array<string, mixed> $line
     */
    public static function productIdOf(array $line): ?string
    {
        $id = $line['externalId'] ?? null;

        if ($id === null || $id === '') {
            $attributes = is_array($line['attributes'] ?? null) ? $line['attributes'] : [];
            $id = $attributes['productId'] ?? null;
        }

        if (is_int($id) || is_float($id)) {
            $id = (string) (int) $id;
        }

        return is_string($id) && trim($id) !== '' ? trim($id) : null;
    }
}

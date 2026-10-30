<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Properties\Core\Models\ConnectedStoreProduct;
use Siren\Properties\Core\Models\Property;
use Siren\Properties\Core\Services\ConnectedStoreProductCatalog;
use Siren\Properties\Core\Services\PropertyService;

/**
 * The connected properties whose products the Product owners screen lists, one
 * source for each commerce integration of each property: WooCommerce, Easy
 * Digital Downloads, North Commerce, LifterLMS, LearnDash and Gravity Forms
 * ({@see ConnectedStoreProductCatalog::PLATFORMS}).
 *
 * A property's integration is a source once Cloud knows something about its
 * products: the property sent its catalog ({@see ConnectedStoreProductCatalog}),
 * or its product panel or migration already set owners. The source's slug is
 * the platform and the property's Property, `edd@property:5`. It is also how
 * Cloud keys the property's product mappings, so the same slug names the
 * mapping type the property's product panel reads and writes:
 * `edd_product@property:5` ({@see ProductOwnershipService::productType()}).
 *
 * The properties come from the organization's Properties, which only ever hold
 * the current organization's, so another organization's property has no source
 * here and cannot be named.
 */
class ConnectedStoreProductSources
{
    /** What a property's source reports as its kind, as against an inbound source's. */
    public const KIND = 'property';

    public function __construct(
        protected PropertyService $properties,
        protected ConnectedStoreProductCatalog $catalog,
        protected MappingDatastore $mappings
    ) {
    }

    /**
     * The source slug of one platform in one property.
     */
    public static function slug(string $platform, int $propertyId): string
    {
        return ForwardedBinding::qualify($platform, $propertyId);
    }

    /**
     * The platform and property a source slug names, or null for a slug that
     * names no property, such as `stripe`.
     *
     * @return array{platform: string, propertyId: int}|null
     */
    public static function parse(string $slug): ?array
    {
        $propertyId = ForwardedBinding::propertyOf($slug);
        $platform = ForwardedBinding::unqualify($slug);

        if ($propertyId === null || !isset(ConnectedStoreProductCatalog::PLATFORMS[$platform]) || self::slug($platform, $propertyId) !== $slug) {
            return null;
        }

        return ['platform' => $platform, 'propertyId' => $propertyId];
    }

    /**
     * The properties whose products can be owned here, in Property order.
     *
     * @return list<array{slug: string, label: string, platform: string, kind: string, propertyId: int}>
     * @throws DatastoreErrorException
     */
    public function sources(): array
    {
        $sources = [];

        foreach ($this->properties->all() as $property) {
            foreach (array_keys(ConnectedStoreProductCatalog::PLATFORMS) as $platform) {
                if (!$this->knowsProducts($property->getId(), $platform)) {
                    continue;
                }

                $sources[] = [
                    'slug' => self::slug($platform, $property->getId()),
                    'label' => self::labelFor($property, $platform),
                    'platform' => $platform,
                    'kind' => self::KIND,
                    'propertyId' => $property->getId(),
                ];
            }
        }

        // By the property's name, then each property's platforms in the order the catalog names them.
        $order = array_flip(array_keys(ConnectedStoreProductCatalog::PLATFORMS));
        usort($sources, fn(array $a, array $b): int => [$a['label'], $a['propertyId'], $order[$a['platform']]] <=> [$b['label'], $b['propertyId'], $order[$b['platform']]]);

        return $sources;
    }

    /**
     * @return string[]
     * @throws DatastoreErrorException
     */
    public function slugs(): array
    {
        return array_column($this->sources(), 'slug');
    }

    /**
     * What a merchant calls the property: its name, or its site address when
     * it has no name.
     */
    public static function labelFor(Property $property, string $platform): string
    {
        $name = trim($property->getName());

        return $name !== '' ? $name : $property->getSiteUrl();
    }

    /**
     * The products of one property to list: those matching the search, and the
     * ones that already have owners, which come with whatever the catalog
     * knows about them.
     *
     * @param array<string, true> $ownedIds The property's product ids that have owners.
     * @return list<ConnectedStoreProduct>
     * @throws DatastoreErrorException
     */
    public function products(int $propertyId, string $platform, string $search, array $ownedIds): array
    {
        $listed = [];

        foreach ($this->catalog->list($propertyId, $platform, $search, ConnectedStoreProductCatalog::MAX_BATCH) as $product) {
            $listed[$product->getExternalId()] = $product;
        }

        $missing = array_values(array_diff(array_map('strval', array_keys($ownedIds)), array_keys($listed)));

        foreach (array_chunk($missing, ConnectedStoreProductCatalog::MAX_BATCH) as $chunk) {
            $listed += $this->catalog->findMultiple($propertyId, $platform, $chunk);
        }

        return array_values($listed);
    }

    /**
     * One product of a property, as the catalog last heard of it.
     *
     * @throws DatastoreErrorException
     */
    public function product(int $propertyId, string $platform, string $productId): ?ConnectedStoreProduct
    {
        return $this->catalog->find($propertyId, $platform, $productId);
    }

    /**
     * Whether Cloud knows of a product of the property: a catalog row, or an
     * owner.
     *
     * @throws DatastoreErrorException
     */
    protected function knowsProducts(int $propertyId, string $platform): bool
    {
        if ($this->catalog->hasProducts($propertyId, $platform)) {
            return true;
        }

        return $this->mappings->andWhere([
            ['column' => 'externalType', 'operator' => '=', 'value' => ProductOwnershipService::productType(self::slug($platform, $propertyId))],
            ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnershipService::OWNER_LOCAL_TYPE],
        ], 1) !== [];
    }
}

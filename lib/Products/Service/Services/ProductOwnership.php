<?php

namespace Siren\Products\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Products\Core\Events\ProductOwnersReplaced;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastore;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\Products\Core\Services\ProductOwnerRecords;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Sets who earns from a Siren product.
 *
 * Owners belong to the product. While older plugins still read owner
 * mappings, every change is also written as the owner mappings of each of
 * the product's listings, so a store's panel, an older connector and a
 * rollback all see the product's owners. A product with no listing keeps its
 * owners on the product alone.
 */
class ProductOwnership
{
    public function __construct(
        protected ProductOwnerRecords $owners,
        protected ProductIdentityDatastore $identities,
        protected ProductOwnerService $mappingOwners,
        protected ?EventStrategy $events = null
    ) {
    }

    /**
     * @param list<int> $collaboratorIds
     * @return array{added: list<int>, removed: list<int>}
     * @throws TooManyProductOwnersException When the list names more than a product can keep. Nothing is written.
     * @throws DatastoreErrorException
     */
    public function replace(int $productId, array $collaboratorIds): array
    {
        $changes = $this->owners->replace($productId, $collaboratorIds);
        $owners = $this->owners->owners($productId);

        foreach ($this->listingsOf($productId) as $listing) {
            $platformId = (string) $listing->getPlatformId();

            if ($platformId !== '' && strlen($platformId) <= Mapping::EXTERNAL_ID_MAX_LENGTH) {
                $this->mappingOwners->replace(self::ownerTypeOf($listing), $platformId, $owners);
            }
        }

        if ($changes['added'] !== [] || $changes['removed'] !== []) {
            $this->events?->broadcast(new ProductOwnersReplaced($productId, $changes['added'], $changes['removed']));
        }

        return $changes;
    }

    /**
     * @return list<ProductIdentity>
     * @throws DatastoreErrorException
     */
    protected function listingsOf(int $productId): array
    {
        return array_values(array_filter(
            $this->identities->andWhere([['column' => 'productId', 'operator' => '=', 'value' => $productId]]),
            fn($row) => $row instanceof ProductIdentity
        ));
    }

    /**
     * The owner mapping type a listing's owners are kept under: plain on a
     * WordPress install or for Property 0, qualified by the Property on
     * Siren Cloud.
     */
    public static function ownerTypeOf(ProductIdentity $listing): string
    {
        $type = $listing->getIntegration() . '_product';

        return $listing->getPropertyId() === Fields::EVERY_PROPERTY ? $type : ForwardedBinding::qualify($type, $listing->getPropertyId());
    }
}

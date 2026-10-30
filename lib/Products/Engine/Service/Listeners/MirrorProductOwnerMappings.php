<?php

namespace Siren\Products\Engine\Service\Listeners;

use Siren\Products\Core\Support\ProductTypeNames;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\Products\Core\Models\ProductOwner;
use Siren\Products\Core\Services\ProductOwnerRecords;
use Siren\Products\Core\Services\ProductRecordService;

/**
 * Keeps a Siren product's owners in step with the owner mappings that the
 * panels, the Product owners screen, the mapping routes, recipes, the
 * migration channel and collaborator merges still write.
 *
 * It listens at the datastore, so every writer is covered without changing
 * any of them. Each mapping type names a listing: `wc_product` a WooCommerce
 * product on a WordPress install, or one carried over from before Properties
 * on Siren Cloud, and `wc_product@property:5` the one at Property 5. When a
 * listing's owner mappings change, its Siren product, created when Siren
 * didn't know the listing yet, takes the owners the mappings hold now.
 * Owners belong to the product, so an older panel's change on one store sets
 * the owners of the whole product.
 *
 * It's registered with the Products engine, so a site that reads its records
 * from Siren Cloud mirrors nothing, and Siren Cloud mirrors what the site
 * writes there. A failure is logged. The mapping write stands, and the next
 * change brings the product back in step.
 *
 * @implements CanHandle<RecordCreated|RecordUpdated|RecordDeleted>
 */
class MirrorProductOwnerMappings implements CanHandle
{
    public function __construct(
        protected ProductOwnerService $mappingOwners,
        protected ProductRecordService $records,
        protected ProductOwnerRecords $owners,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        foreach ($this->listingsOf($event) as [$type, $productId]) {
            $this->mirror($type, $productId);
        }
    }

    /**
     * The owner types and product ids a mapping write touched, each once:
     * before and after, when an update moved a row.
     *
     * @return list<array{0: string, 1: string}>
     */
    protected function listingsOf(Event $event): array
    {
        $rows = [];

        if ($event instanceof RecordCreated) {
            $mapping = $event->getRecord();

            if ($mapping instanceof Mapping) {
                $rows[] = $mapping->getIdentity();
            }
        } elseif (($event instanceof RecordUpdated || $event instanceof RecordDeleted) && $event->getType() === Mapping::class) {
            $rows[] = $event->getIdentity();

            if ($event instanceof RecordUpdated) {
                $rows[] = [...$event->getIdentity(), ...$event->getData()];
            }
        }

        $listings = [];

        foreach ($rows as $row) {
            $type = (string) ($row['externalType'] ?? '');
            $productId = (string) ($row['externalId'] ?? '');

            if (($row['localType'] ?? null) === ProductOwnerService::OWNER_LOCAL_TYPE && self::integrationOf($type) !== null) {
                $listings[$type . "\n" . $productId] = [$type, $productId];
            }
        }

        return array_values($listings);
    }
    protected function mirror(string $type, string $productId): void
    {
        $integration = self::integrationOf($type);

        if ($integration === null || trim($productId) === '') {
            return;
        }

        try {
            $owners = $this->mappingOwners->owners($type, $productId);
            $listing = $this->records->ensure(ForwardedBinding::propertyOf($type) ?? 0, $integration, $productId, '', '', false);

            if ($listing === null) {
                return;
            }

            $kept = array_slice($owners, 0, ProductOwner::MAX_PER_PRODUCT);

            if (count($kept) < count($owners)) {
                $this->logger->warning(sprintf('Product %s %s has more owner mappings than a product can keep. Its Siren product keeps the first %d.', $type, $productId, ProductOwner::MAX_PER_PRODUCT));
            }

            $this->owners->replace($listing->getProductId(), $kept);
        } catch (DatastoreErrorException|TooManyProductOwnersException $e) {
            $this->logger->logException($e, 'Siren could not bring a product\'s owners in step with its owner mappings.');
        }
    }

    /**
     * The integration an owner type names, such as `wc` for
     * `wc_product@property:5`, or null for any other kind of link.
     */
    public static function integrationOf(string $type): ?string
    {
        return ProductTypeNames::ofOwnerType($type);
    }
}

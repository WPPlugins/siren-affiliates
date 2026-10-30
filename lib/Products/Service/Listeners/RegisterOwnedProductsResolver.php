<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Products\Core\Datastores\ProductOwner\Interfaces\ProductOwnerDatastore;
use Siren\Products\Core\Models\ProductOwner;
use Siren\Products\Service\Services\ProductCatalog;

/**
 * Adds `products` to a collaborator's fields: the products they earn from,
 * by name and id only, for the portal's "Your products" and the
 * collaborator's page. A product merged into another shows as the one it
 * was merged into.
 *
 * @implements CanHandle<CollaboratorResolverRegistryInitiated>
 */
class RegisterOwnedProductsResolver implements CanHandle
{
    public function __construct(
        protected ProductOwnerDatastore $owners,
        protected ProductCatalog $catalog,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addResolver('products', fn(Collaborator $collaborator): array => $this->productsOf($collaborator->getId()));
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    protected function productsOf(int $collaboratorId): array
    {
        try {
            $products = [];

            foreach ($this->owners->andWhere([['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]]) as $owner) {
                $product = $owner instanceof ProductOwner ? $this->catalog->survivorOf(self::productIdOf($owner)) : null;

                if ($product !== null) {
                    $products[$product->getId()] = ['id' => $product->getId(), 'name' => $product->getName()];
                }
            }

            usort($products, fn(array $a, array $b) => strcasecmp($a['name'], $b['name']));

            return $products;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }
    }

    protected static function productIdOf(ProductOwner $owner): int
    {
        return $owner->getProductId();
    }
}

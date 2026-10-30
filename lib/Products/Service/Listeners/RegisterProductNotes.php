<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Products\Service\Services\ProductCatalog;

/**
 * Makes a Siren product a record notes link to.
 *
 * - The `product` source fills `productId` and `productName` from the
 *   product, followed through merges, so a note about a merged product names
 *   the one it was merged into.
 * - The owner blueprints say who now earns from the product, or no longer
 *   does, on every store that sells it.
 *
 * @implements CanHandle<NoteBlueprintRegistryInitiated|NoteSourceDataResolverRegistryInitiated>
 */
class RegisterProductNotes implements CanHandle
{
    public const OWNER_LINKED = 'product_owner_linked';
    public const OWNER_UNLINKED = 'product_owner_unlinked';
    public const PRODUCTS_MERGED = 'products_merged';
    public const LISTING_SPLIT = 'product_listing_split';

    public function __construct(
        protected ProductCatalog $catalog,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @return array<string, string>
     */
    public static function templates(): array
    {
        return [
            self::OWNER_LINKED => '{collaboratorName} now earns from {productName}.',
            self::OWNER_UNLINKED => '{collaboratorName} no longer earns from {productName}.',
            self::PRODUCTS_MERGED => '{mergedNames} merged into {productName}.',
            self::LISTING_SPLIT => 'A store listing of {fromName} was split off into {intoName}.',
        ];
    }

    public function handle(Event $event): void
    {
        if ($event instanceof NoteBlueprintRegistryInitiated) {
            foreach (self::templates() as $key => $template) {
                $event->addNote($key, fn(array $data) => $template);
            }

            return;
        }

        /** @var NoteSourceDataResolverRegistryInitiated $event */
        $event->addResolver('product', fn(int $id): array => $this->resolve($id));
    }

    /**
     * @return array{productId?: int, productName?: string}
     */
    protected function resolve(int $id): array
    {
        try {
            $product = $this->catalog->survivorOf($id);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Could not read the product a note points at.');

            return [];
        }

        return $product === null ? [] : ['productId' => $product->getId(), 'productName' => $product->getName()];
    }
}

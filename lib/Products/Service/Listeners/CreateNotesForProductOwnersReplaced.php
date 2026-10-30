<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastore;
use Siren\Products\Core\Events\ProductOwnersReplaced;
use Siren\Products\Core\Models\ProductIdentity;
use Throwable;

/**
 * Writes one note for each collaborator a product gained or lost.
 *
 * Each note links the product, the collaborator, and the Property of every
 * store that sells the product now, so it shows in the product's activity,
 * the collaborator's and each store's. A member who can't reach one of those
 * stores doesn't see it, because the change reaches that store too.
 *
 * @implements CanHandle<ProductOwnersReplaced>
 */
class CreateNotesForProductOwnersReplaced implements CanHandle
{
    public function __construct(
        protected NoteCreateService $notes,
        protected ProductIdentityDatastore $identities,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ProductOwnersReplaced $event
     */
    public function handle(Event $event): void
    {
        try {
            $properties = $this->propertiesOf($event->productId);
        } catch (Throwable $e) {
            $this->logger->error('Could not read the stores of a product whose owners changed: ' . $e->getMessage());
            $properties = [];
        }

        foreach ($event->removedCollaboratorIds as $collaboratorId) {
            $this->note(RegisterProductNotes::OWNER_UNLINKED, $event->productId, $collaboratorId, $properties);
        }

        foreach ($event->addedCollaboratorIds as $collaboratorId) {
            $this->note(RegisterProductNotes::OWNER_LINKED, $event->productId, $collaboratorId, $properties);
        }
    }

    /**
     * @param list<int> $properties
     */
    protected function note(string $key, int $productId, int $collaboratorId, array $properties): void
    {
        $sources = [
            ['sourceId' => $productId, 'sourceType' => 'product'],
            ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'],
        ];

        foreach ($properties as $propertyId) {
            $sources[] = ['sourceId' => $propertyId, 'sourceType' => 'property'];
        }

        try {
            $this->notes->createNote($key, 'product', $productId, $sources);
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * The Properties of the stores that sell the product now.
     *
     * @return list<int>
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    protected function propertiesOf(int $productId): array
    {
        $properties = [];

        $listings = array_filter(
            $this->identities->andWhere([['column' => 'productId', 'operator' => '=', 'value' => $productId], ['column' => 'deleted', 'operator' => '=', 'value' => 0]]),
            fn($listing) => $listing instanceof ProductIdentity
        );

        foreach ($listings as $listing) {
            $propertyId = self::propertyOf($listing);

            if ($propertyId > 0) {
                $properties[$propertyId] = $propertyId;
            }
        }

        return array_values($properties);
    }

    protected static function propertyOf(ProductIdentity $listing): int
    {
        return $listing->getPropertyId();
    }
}

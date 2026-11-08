<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Models\Property;

/**
 * Fills in the details of the records a Property's activity links to:
 *
 *  - `property`: `propertyId` and `propertyName`, the Property's name or,
 *    when it has none, its address.
 *
 * A member the activity links is not filled in here. The note reader reads the
 * member's address from the member lookup, for the whole page of notes at
 * once ({@see \Siren\Notes\Service\Listeners\RegisterExtendedNoteResolvers}).
 *
 * A record that is gone adds nothing, and nothing is logged, as the default
 * resolvers do.
 *
 * @see \Siren\Notes\Service\Listeners\RegisterDefaultNoteSourceDataResolvers
 * @implements CanHandle<NoteSourceDataResolverRegistryInitiated>
 */
class RegisterPropertyNoteSourceDataResolvers implements CanHandle
{
    public function __construct(
        protected PropertyDatastore $properties,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param NoteSourceDataResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addResolver('property', fn(int $id): array => $this->safely(fn(): array => $this->resolveProperty($id)));
    }

    /**
     * @param callable(): array<string, mixed> $resolver
     * @return array<string, mixed>
     */
    private function safely(callable $resolver): array
    {
        try {
            return $resolver();
        } catch (RecordNotFoundException $e) {
            return [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Could not read the record a note points at.');

            return [];
        }
    }

    /**
     * @return array{propertyId?: int, propertyName?: string}
     * @throws DatastoreErrorException
     */
    protected function resolveProperty(int $id): array
    {
        $property = $this->properties->find($id);

        if (!$property instanceof Property) {
            return [];
        }

        $name = trim($property->getName());

        return [
            'propertyId' => $property->getId(),
            'propertyName' => $name !== '' ? $name : $property->getSiteUrl(),
        ];
    }
}

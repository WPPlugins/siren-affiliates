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
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore;
use Siren\Users\Core\Models\User;

/**
 * Fills in the details of the records a Property's activity links to:
 *
 *  - `property`: `propertyId` and `propertyName`, the Property's name or,
 *    when it has none, its address.
 *  - `user`: `memberEmail`, for a member whose access to a Property changed.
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
        protected UserDatastore $users,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param NoteSourceDataResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addResolver('property', fn(int $id): array => $this->safely(fn(): array => $this->resolveProperty($id)));
        $event->addResolver('user', fn(int $id): array => $this->safely(fn(): array => $this->resolveUser($id)));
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

    /**
     * @return array{memberEmail?: string}
     * @throws DatastoreErrorException
     */
    protected function resolveUser(int $id): array
    {
        $user = $this->users->find($id);

        return $user instanceof User ? ['memberEmail' => $user->getEmail()] : [];
    }
}

<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Models\Property;
use Siren\StoreRecords\Core\Interfaces\StoreNames;

/**
 * Siren Cloud's store names: each Property's name, or its site address when
 * it has none. Every store and an unknown one have no name.
 */
class PropertyStoreNames implements StoreNames
{
    /** @var array<int, string|null> */
    protected array $known = [];

    public function __construct(protected PropertyDatastore $properties)
    {
    }

    public function nameOf(int $propertyId): ?string
    {
        if ($propertyId <= 0) {
            return null;
        }

        if (!array_key_exists($propertyId, $this->known)) {
            try {
                $property = $this->properties->find($propertyId);
            } catch (RecordNotFoundException | DatastoreErrorException $e) {
                $property = null;
            }

            $this->known[$propertyId] = $property instanceof Property ? self::nameOfProperty($property) : null;
        }

        return $this->known[$propertyId];
    }

    protected static function nameOfProperty(Property $property): string
    {
        $name = trim($property->getName());

        return $name !== '' ? $name : $property->getSiteUrl();
    }
}

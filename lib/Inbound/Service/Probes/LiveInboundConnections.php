<?php

namespace Siren\Inbound\Service\Probes;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\ProductOwnerCatalogService;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Models\Property;
use Siren\Reporting\Core\Models\WatchedConnection;

/**
 * The organization's live store connections, for the health scan.
 *
 * A live connection counts once it has a signing secret. A test-mode
 * connection never takes real sales in, so it is not checked.
 */
class LiveInboundConnections
{
    public function __construct(
        protected InboundConnectionService $connections,
        protected PropertyDatastore $properties
    ) {
    }

    /**
     * @return list<InboundConnection>
     * @throws DatastoreErrorException
     */
    public function all(?string $sourceSlug = null): array
    {
        $live = [];

        foreach ($this->connections->allConnectionPropertyIds() as $propertyId) {
            foreach ($this->connections->connectionsOf($propertyId) as $connection) {
                if ($connection->isTest() || $connection->getSigningSecret() === '' || $connection->getPropertyId() === null) {
                    continue;
                }

                if ($sourceSlug !== null && $connection->getSourceSlug() !== $sourceSlug) {
                    continue;
                }

                $live[] = $connection;
            }
        }

        return $live;
    }

    /**
     * The connection as the health scan watches it.
     */
    public function watched(InboundConnection $connection, ?DateTimeImmutable $lastActivityAt): WatchedConnection
    {
        $propertyId = (int) $connection->getPropertyId();
        $slug = $connection->getSourceSlug();

        return new WatchedConnection(
            WatchedConnection::KIND_INBOUND,
            WatchedConnection::inboundKey($propertyId, $slug),
            $propertyId,
            $this->propertyName($propertyId),
            $slug,
            ProductOwnerCatalogService::labelFor($slug),
            $lastActivityAt,
            null,
            ['connection' => $connection]
        );
    }

    /** The store connection a watched connection stands for, or null when it is another kind. */
    public static function connectionOf(WatchedConnection $watched): ?InboundConnection
    {
        $connection = $watched->context['connection'] ?? null;

        return $watched->kind === WatchedConnection::KIND_INBOUND && $connection instanceof InboundConnection ? $connection : null;
    }

    protected function propertyName(int $propertyId): string
    {
        try {
            $property = $this->properties->find($propertyId);
        } catch (RecordNotFoundException | DatastoreErrorException) {
            return '';
        }

        return $property instanceof Property ? $property->getName() : '';
    }
}

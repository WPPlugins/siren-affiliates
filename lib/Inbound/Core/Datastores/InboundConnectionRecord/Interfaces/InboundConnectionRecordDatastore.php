<?php

namespace Siren\Inbound\Core\Datastores\InboundConnectionRecord\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Inbound\Core\Models\InboundConnectionRecord;

/**
 * The stored inbound connections of the current org.
 *
 * Reads and writes are tenant scoped. The two owner lookups are the only
 * calls that cross orgs, because a webhook token and a storefront key are how
 * Cloud finds the org in the first place.
 */
interface InboundConnectionRecordDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * The connection that owns a webhook URL token, in any org.
     */
    public function findOwnerByToken(string $token): ?InboundConnectionRecord;

    /**
     * The live connection that owns a storefront key for a source, in any org.
     */
    public function findOwnerByStorefrontKey(string $sourceSlug, string $storefrontKey): ?InboundConnectionRecord;

    /**
     * Drops every cached copy of one connection, for code that changed its
     * row with its own query, such as the pass that seals its secrets again.
     * Runs in the current org.
     */
    public function forgetCachedConnection(int $id): void;

    /**
     * Every org that has at least one connection, for the startup move.
     *
     * @return int[]
     */
    public function orgIdsWithConnections(): array;
}

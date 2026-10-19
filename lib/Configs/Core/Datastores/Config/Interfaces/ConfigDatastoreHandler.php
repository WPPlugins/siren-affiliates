<?php

namespace Siren\Configs\Core\Datastores\Config\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface ConfigDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * Finds raw identity-field rows matching the given condition groups.
     *
     * Unlike where(), this is NOT tenant-scoped and returns the table's
     * identity columns (including orgId on multi-tenant platforms) rather
     * than hydrated Config models — the Config model deliberately carries no
     * tenant column. Use it for lookups that must span tenants, such as
     * resolving which org owns an inbound webhook token.
     *
     * Implemented by the shared database handler trait.
     *
     * @param array<int, array{type: string, clauses: array<int, array{column: string, operator: string, value: mixed}>}> $conditions Condition groups.
     * @param int|null $limit
     * @param int|null $offset
     * @return array<int, array<string, mixed>> Identity-field rows.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     *
     * @see \Siren\Vendor\PHPNomad\Database\Traits\WithDatastoreHandlerMethods::findIds()
     * @see \Siren\SaaS\Auth\InboundTokenAuthMiddleware
     */
    public function findIds(array $conditions, ?int $limit = null, ?int $offset = null): array;

    /**
     * Drops every cached copy of one setting in the current org.
     *
     * For code that changes a stored row without going through this
     * datastore, such as the startup pass that encrypts credentials with a
     * compare-and-swap update, so later reads load the new row.
     *
     * @param string $type
     * @param string $subtype
     * @param string $key
     * @return void
     * @see \Siren\SaaS\Database\ConfigSecretEncryptionMigration
     */
    public function forgetCachedSetting(string $type, string $subtype, string $key): void;

    /**
     * Like where(), but returns each value as it is stored, without opening
     * it.
     *
     * For callers that open a value themselves, against the address they
     * asked for rather than the row's stored spelling. The table's collation
     * returns a row stored as `strípe` for a lookup of `stripe`, and that
     * stored spelling is not one the protector recognizes.
     *
     * @param array<mixed> $conditions Condition groups, as where() takes them.
     * @param positive-int|null $limit
     * @return array<int, \Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel>
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     * @see \Siren\Configs\Core\Datastores\Config\ConfigDatastore::getConfig()
     */
    public function whereStored(array $conditions, ?int $limit = null): array;
}
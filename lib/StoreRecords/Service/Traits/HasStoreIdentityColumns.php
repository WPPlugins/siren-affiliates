<?php

namespace Siren\StoreRecords\Service\Traits;

use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateModifiedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * The column set and keys every `{kind}Identities` table shares, for a table
 * that also uses {@see \Siren\Organizations\Service\Traits\HasTenantColumns}.
 *
 * Each kind passes the column that names its Siren record, such as
 * `couponId`, and its own columns: the ones it is matched by, such as a
 * coupon's code, and any other a kind needs, such as the last-seen time a
 * product import prunes by. The shared columns keep the same names and
 * meanings in every kind, set out in {@see Fields}.
 *
 * The table should implement
 * {@see \Siren\Properties\Core\Interfaces\PropertyReferenceTable}: an
 * identity's `propertyId` names the store whose copy it is, not where the row
 * came from, so Siren Cloud must not stamp or filter it by the request's
 * Property.
 */
trait HasStoreIdentityColumns
{
    /**
     * The shared columns, with the kind's record column and its own columns
     * in place.
     *
     * @param string $recordIdColumn Such as `couponId`.
     * @param list<Column> $kindColumns The kind's own columns, such as its match columns.
     * @return list<Column>
     */
    protected function storeIdentityColumns(string $recordIdColumn, array $kindColumns): array
    {
        return array_values($this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column($recordIdColumn, 'BIGINT', null, 'NOT NULL'),
            new Column(Fields::PROPERTY_ID, 'BIGINT', null, 'NOT NULL DEFAULT ' . Fields::EVERY_PROPERTY),
            new Column(Fields::INTEGRATION, 'VARCHAR', [Fields::INTEGRATION_LENGTH], "NOT NULL DEFAULT ''"),
            // NULL until Siren learns the store's id, so the platform key
            // holds only for identities that have one.
            new Column(Fields::PLATFORM_ID, 'VARCHAR', [Fields::PLATFORM_ID_LENGTH], 'DEFAULT NULL'),
            ...$kindColumns,
            new Column(Fields::DELETED, 'TINYINT', [1], 'NOT NULL DEFAULT 0'),
            (new DateCreatedFactory())->toColumn(),
            // The store's time of the change, as its event reported it.
            (new DateModifiedFactory())->toColumn(),
        ]));
    }

    /**
     * The shared keys, followed by the kind's own indices.
     *
     * One store copy is one identity: the platform key is unique on
     * `(orgId, propertyId, integration, platformId)`. Property 0 and the empty
     * integration count as values here, so two "every store" copies of one
     * store id collide as two concrete ones do.
     *
     * @param list<Index> $indices The kind's own indices, such as on its match columns.
     * @return list<Index>
     */
    protected function storeIdentityIndices(string $recordIdColumn, array $indices): array
    {
        return array_values($this->mergeTenantIndices([
            new Index(
                $this->tenantColumns->scopeIndex([Fields::PROPERTY_ID, Fields::INTEGRATION, Fields::PLATFORM_ID]),
                Fields::PLATFORM_KEY_INDEX,
                'UNIQUE'
            ),
            new Index([$recordIdColumn], $recordIdColumn . 'Index', 'INDEX'),
            ...$indices,
        ]));
    }
}

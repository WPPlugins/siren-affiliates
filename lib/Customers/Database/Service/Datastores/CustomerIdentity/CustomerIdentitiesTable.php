<?php

namespace Siren\Customers\Database\Service\Datastores\CustomerIdentity;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;
use Siren\Properties\Core\Interfaces\PropertyReferenceTable;
use Siren\StoreRecords\Service\Traits\HasStoreIdentityColumns;

/**
 * What each store knows a customer by, one row for each
 * ({@see \Siren\Customers\Core\Models\CustomerIdentity}), with the column
 * set every identity table shares.
 *
 * One store customer is one row, by the platform key. A guest has no store
 * id, so among a store's live guest identities one email hash is one row,
 * which the database handler enforces under a lock.
 *
 * The email is never stored, only its keyed hash. The name is kept for the
 * merchant's eyes.
 *
 * Implements {@see PropertyReferenceTable}: `propertyId` names the store the
 * customer belongs to, not where the row came from, so it opts out of
 * Property origin scoping. Org scoping still applies.
 */
class CustomerIdentitiesTable extends Table implements PropertyReferenceTable
{
    use HasTenantColumns;
    use HasStoreIdentityColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    ) {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    public function getUnprefixedName(): string
    {
        return 'customerIdentities';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'customerIdentity';
    }

    public function getAlias(): string
    {
        return 'custident';
    }

    public function getTableVersion(): string
    {
        return '2';
    }

    /**
     * @return Column[]
     */
    public function getColumns(): array
    {
        return $this->storeIdentityColumns('customerId', [
            // An HMAC of the email under the org's key. Empty when the store named none.
            new Column('emailHash', 'VARCHAR', [CustomerIdentity::EMAIL_HASH_LENGTH], "NOT NULL DEFAULT ''"),
            // The key that made the hash, so the key can change.
            new Column('emailKeyId', 'VARCHAR', [CustomerIdentity::EMAIL_KEY_ID_LENGTH], "NOT NULL DEFAULT ''"),
            // The name the store last reported, for the merchant's eyes.
            new Column('name', 'VARCHAR', [CustomerIdentity::NAME_LENGTH], "NOT NULL DEFAULT ''"),
            // When a sale, sign-in or store event last named this identity.
            new Column('lastSeenAt', 'DATETIME', null, 'DEFAULT NULL'),
            // The two account facts the last sale the store forwarded for
            // this identity stated: whether the customer holds an account
            // there, and whether it is the store's staff. 1, 0, or NULL for
            // "can't tell". Only Siren Cloud writes or reads them, and its
            // column sync adds them on boot (Application::migrate()).
            // WordPress creates the table with CREATE TABLE IF NOT EXISTS and
            // never reads the version below, so a site that has the older
            // table keeps it as it is, and no upgrade routine adds the
            // columns there: a standalone site reads, creates, renames and
            // deletes identities without them, and an identity from such a
            // table says "can't tell" (CustomerIdentitiesOlderTableFlowTest).
            // The version is raised to say the definition changed.
            new Column(CustomerIdentity::HOLDS_ACCOUNT_COLUMN, 'TINYINT', [1], 'NULL DEFAULT NULL'),
            new Column(CustomerIdentity::STAFF_COLUMN, 'TINYINT', [1], 'NULL DEFAULT NULL'),
        ]);
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->storeIdentityIndices('customerId', [
            // A guest's key at its store, and the same email across stores.
            new Index($this->tenantColumns->scopeIndex(['emailHash', 'propertyId', 'integration']), 'emailHashIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['lastSeenAt']), 'lastSeenIndex', 'INDEX'),
        ]);
    }
}

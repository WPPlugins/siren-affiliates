<?php

namespace Siren\Collaborators\Database\Service\Datastores\ReleasedDistributorMemberships;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableExistsStrategy;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Collaborators\Core\Interfaces\ReleasedDistributorMemberships;

/**
 * The distributor membership table, by name, for an edition that doesn't
 * ship distributors.
 *
 * Released Lite builds up to 3.6 created this table and let a store add
 * collaborators to distributors. Lite no longer ships the Distributions
 * domain, but a store keeps those rows, and a foreign key ties each one to
 * its collaborator. This names the table so Lite can remove a collaborator's
 * rows before deleting the collaborator, and empty it before the
 * collaborators when deleting its local data. Lite never creates it, and
 * never writes a row to it.
 *
 * @see \Siren\Distributions\Database\Service\Datastores\CollaboratorsDistributors\CollaboratorsDistributorsTable
 */
class ReleasedDistributorMembershipsTable extends Table implements ReleasedDistributorMemberships
{
    public function __construct(
        HasLocalDatabasePrefix $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider $charsetProvider,
        HasCollateProvider $collateProvider,
        TableSchemaService $tableSchemaService,
        protected TableExistsStrategy $tables,
        protected QueryStrategy $queries
    ) {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
    }

    /** @inheritDoc */
    public function removeFor(int $collaboratorId): void
    {
        if (!$this->tables->exists($this->getName())) {
            return;
        }

        $this->queries->delete($this, ['collaboratorId' => $collaboratorId]);
    }

    public function getUnprefixedName(): string
    {
        return 'collaboratorsDistributors';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'collaboratorsDistributors';
    }

    public function getAlias(): string
    {
        return 'collaboratorDistributor';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    public function getColumns(): array
    {
        return [
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            new Column('distributorId', 'BIGINT', null, 'NOT NULL'),
        ];
    }

    public function getIndices(): array
    {
        return [
            new Index(['distributorId', 'collaboratorId'], null, 'PRIMARY KEY'),
        ];
    }

    public function getFieldsForIdentity(): array
    {
        return ['collaboratorId', 'distributorId'];
    }
}

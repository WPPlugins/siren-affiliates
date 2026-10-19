<?php

namespace Siren\Fulfillments\Database\Service\Datastores\Payout;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateModifiedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Fulfillments\Core\Services\PayoutFailureReasonSanitizer;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

class PayoutsTable extends Table
{
    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    )
    {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'payouts';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'pout';
    }

    public function getTableVersion(): string
    {
        return '5';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            new Column('fulfillmentId', 'BIGINT', null, 'NOT NULL'),
            new Column('currency','VARCHAR',[50],'NOT NULL'),
            new Column('status','VARCHAR',[50],'NOT NULL'),
            new Column('value', 'BIGINT', null),
            new Column('datePaid', 'TIMESTAMP', null),
            // Why and when the last automatic attempt to send this payout
            // failed. Both are NULL until an attempt fails and are cleared
            // when the payout is paid or put back to unpaid. The reason is
            // the provider's message after PayoutFailureReasonSanitizer has
            // masked anything shaped like a credential and cut it to length.
            new Column('failureReason', 'VARCHAR', [PayoutFailureReasonSanitizer::MAX_LENGTH], 'NULL DEFAULT NULL'),
            new Column('dateFailed', 'TIMESTAMP', null, 'NULL DEFAULT NULL'),
            // The Property whose migration brought it in store credit, while
            // an org admin has not approved that store's imported store
            // credit. Negative once rejected. Held money can't be paid out.
            new Column('heldForProperty', 'BIGINT', null, 'NULL DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn()
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['fulfillmentId'], 'fulfillmentIdIndex', 'INDEX'),
            new Index(['collaboratorId'], 'collaboratorIdIndex', 'INDEX'),
            new Index(['heldForProperty'], 'heldForPropertyIndex', 'INDEX'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'payout';
    }
}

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

    /** The width of the waiting reason column. Each reason is a short key. */
    public const WAITING_REASON_LENGTH = 64;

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
        return '6';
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
            // Why an unpaid payout waits on its collaborator, such as a
            // collaborator with no connected Stripe account, and when that
            // wait began. Both are NULL for a payout that never waited, and
            // are cleared when it is paid or put back to unpaid by hand.
            new Column('waitingReason', 'VARCHAR', [self::WAITING_REASON_LENGTH], 'NULL DEFAULT NULL'),
            new Column('dateWaiting', 'TIMESTAMP', null, 'NULL DEFAULT NULL'),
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
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'payout';
    }
}

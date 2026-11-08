<?php

namespace Siren\Fulfillments\Database\Service\Datastores\Payout;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastoreHandler;
use Siren\Fulfillments\Core\Models\Adapters\PayoutAdapter;
use Siren\Fulfillments\Core\Models\Payout;

class PayoutDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements PayoutDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        PayoutsTable $table,
        PayoutAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Payout::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * Every sort ends on the id, so payouts that share a value, such as a run
     * created in one second, keep one order and offset paging neither skips
     * nor repeats them. The query builder takes one ORDER BY field and puts the
     * direction after it, so the first column carries its own direction.
     *
     * @param array<string>|null $select
     * @return $this
     */
    protected function initiateQuery(?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC', ?array $select = null)
    {
        return parent::initiateQuery($limit, $offset, $this->withIdTieBreak($orderBy, $order), $order, $select);
    }

    /**
     * Leaves anything but a plain column name alone, and writes only ASC or DESC
     * into the sort, because the direction can come straight from a request.
     */
    protected function withIdTieBreak(?string $orderBy, string $order): ?string
    {
        if ($orderBy === null || $orderBy === 'id' || preg_match('/^\w+$/', $orderBy) !== 1) {
            return $orderBy;
        }

        return $orderBy . (strtoupper($order) === 'DESC' ? ' DESC' : ' ASC') . ', id';
    }
}

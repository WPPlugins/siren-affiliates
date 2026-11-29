<?php

namespace Siren\Programs\Database\Service\Datastores\Program;

use Siren\Core\Interfaces\SetIfEqualsStrategy;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastoreHandler;
use Siren\Programs\Core\Interfaces\ProgramStatusSwap;
use Siren\Programs\Core\Models\Adapters\ProgramAdapter;
use Siren\Programs\Core\Models\Program;

class ProgramDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProgramDatastoreHandler, ProgramStatusSwap
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ProgramsTable $table,
        ProgramAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        protected SetIfEqualsStrategy $setIfEquals,
        protected UnitOfWork $unitOfWork
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->model = Program::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }

    /**
     * Moves the status with one UPDATE that names the stored status in its
     * condition, through SetIfEqualsStrategy (a constructor dependency), on
     * the row picked by its id inside the current tenant. The handler caches
     * rows and this goes around its own update, so it drops the cached row in
     * both shapes the handler caches it, as CouponUseDatabaseDatastoreHandler::claim() does.
     *
     * The cache is shared between requests on Siren Cloud. A read on another
     * request that began before this write commits sees the row as it was,
     * and can put it back in the cache after the drop above. So the row is
     * dropped again once the unit of work around the write commits, through
     * UnitOfWork::afterCommit() (a constructor dependency), and the next read
     * finds the row as it was saved. On WordPress that second drop waits for
     * the outermost unit's run to end, and where no run is open it runs at
     * once. A failed second drop is logged with the program id and not
     * thrown. A read that began before the
     * commit and writes the cache after this second drop can still leave the
     * old row behind.
     *
     * @inheritDoc
     */
    public function swapStatus(int $programId, string $from, string $to): bool
    {
        $scoped = $this->tenantScoping->decorateCompoundKey(['id' => $programId], $this->table);

        $swapped = $this->setIfEquals->setIfEquals($this->table->getName(), $scoped, 'status', $from, $to);

        $this->forgetCachedRow($programId);

        if ($swapped) {
            $this->unitOfWork->afterCommit(function () use ($programId): void {
                try {
                    $this->forgetCachedRow($programId);
                } catch (\Exception $e) {
                    // The status is saved, so a failed drop can't undo it. It can leave the old row cached.
                    $this->serviceProvider->loggerStrategy->logException($e, sprintf('Could not drop the cached row of program %d after its status write committed. A read may find its old status until the cache entry expires.', $programId), ['programId' => $programId]);
                }
            });
        }

        return $swapped;
    }

    /** @inheritDoc */
    public function forgetCachedRow(int $programId): void
    {
        $this->serviceProvider->cacheableService->delete($this->getCacheContextForItem(['id' => $programId]));
        $this->serviceProvider->cacheableService->delete($this->getBareCacheContextForItem(['id' => $programId]));
    }
}

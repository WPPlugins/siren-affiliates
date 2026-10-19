<?php

namespace Siren\Organizations\Service\Traits;

use Siren\Core\Interfaces\AtomicIncrementStrategy;

/**
 * Gives a tenant-scoped database handler an atomic increment.
 *
 * The row is picked by its id inside the current tenant, the same scope the
 * handler applies to every other read and write. The handler caches rows, and
 * this statement goes around the handler's own update, so the cached row is
 * dropped afterwards and the next read sees the new number. Only a handler
 * that extends the tenant-scoped database handler can use this trait.
 *
 * @see \Siren\Core\Interfaces\CanIncrementAtomically
 */
trait WithAtomicIncrement
{
    protected AtomicIncrementStrategy $atomicIncrement;

    /** @inheritDoc */
    public function increment(int $id, string $column, int $delta, bool $floorAtZero = false): void
    {
        $scoped = $this->tenantScoping->decorateCompoundKey(['id' => $id], $this->table);

        $this->atomicIncrement->increment($this->table->getName(), $column, $delta, $scoped, $floorAtZero);

        // The statement above went around the handler's own update, so the
        // cached row is dropped by hand, in the two shapes the handler's own
        // update drops it. Reads inside a tenant cache a row under its id
        // with the tenant. Reads that span tenants cache it under the bare id.
        $this->serviceProvider->cacheableService->delete($this->getCacheContextForItem(['id' => $id]));
        $this->serviceProvider->cacheableService->delete($this->getBareCacheContextForItem(['id' => $id]));
    }
}

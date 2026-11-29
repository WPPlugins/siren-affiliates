<?php

namespace Siren\Reporting\Service\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use RuntimeException;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Keeps a rollup failure away from the work the rollup counts.
 *
 * A rollup is a total of what the ledger already says, so losing one write
 * costs an out-of-date number. Losing the sale that raised it costs the sale.
 * Inside a unit of work on Siren Cloud a caught write failure still undoes the
 * unit, a deadlock on a rollup row ends its transaction, and the row stays
 * locked until the unit commits. So a rollup writes after the unit is saved,
 * and outside any transaction.
 *
 * On WordPress nothing runs in a transaction, and the write waits for the
 * outermost unit's run to end, as it waits for the commit on Siren Cloud.
 * Where no run is open, the write runs at once.
 *
 * Whatever goes wrong is logged and goes no further. A total that missed a
 * write stays behind until something works it out again. A balance does that
 * on the bucket's next change, because it is summed from the obligations.
 *
 * The Property to stamp and whether this is a test sale can both be put back by
 * the time the unit ends, so they are read when the event fires and restored for
 * the write. A platform with more than one org also restores the org, by binding
 * a version that does ({@see \Siren\SaaS\Organizations\OrgScopedRollupWrites}).
 * WordPress has one tenant and binds no TenantContextProvider, so this class must
 * not ask the container for one.
 *
 * @see \Siren\Core\Interfaces\UnitOfWork::afterCommit()
 */
class RollupWrites
{
    public function __construct(
        protected UnitOfWork $unitOfWork,
        protected PropertyContextProvider $properties,
        protected TestSaleContext $testSales,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Runs a rollup's write once the running unit is saved, under the Property
     * and test sale state of this moment.
     *
     * @param callable(): void $write
     */
    public function afterSave(callable $write): void
    {
        $this->guard(function () use ($write): void {
            $write = $this->underCurrentOrg($write);
            $propertyId = $this->properties->getWritePropertyId();
            $isTest = $this->testSales->isActive();

            $this->unitOfWork->afterCommit(function () use ($write, $propertyId, $isTest): void {
                $this->guard(fn() => $this->runAs($propertyId, $isTest, $write));
            });
        });
    }

    /**
     * Runs part of a rollup and logs whatever it throws. A listener's own
     * catch covers datastore errors. This covers the rest, such as a bug,
     * which would otherwise leave through the event and reach the sale.
     *
     * @param callable(): void $work
     */
    public function guard(callable $work): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            $this->logger->logException(
                $e instanceof \Exception ? $e : new RuntimeException($e->getMessage(), 0, $e),
                'A reporting rollup could not be written. The work it counts was not affected.'
            );
        }
    }

    /**
     * The write, set to run under the org of this moment. A platform with one
     * org has nothing to restore.
     *
     * @param callable(): void $write
     * @return callable(): void
     */
    protected function underCurrentOrg(callable $write): callable
    {
        return $write;
    }

    /**
     * @param callable(): void $write
     */
    protected function runAs(?int $propertyId, bool $isTest, callable $write): void
    {
        $previousPropertyId = $this->properties->getWritePropertyId();
        $this->properties->setWritePropertyId($propertyId);

        try {
            $this->testSales->runIf($isTest, $write);
        } finally {
            $this->properties->setWritePropertyId($previousPropertyId);
        }
    }
}

<?php

namespace Siren\EngineActivity\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\EngineActivity\Service\Datastores\EngineActivityPeriod\EngineActivityPeriodsTable;

/**
 * Ensures the engine-activity meter table exists on every boot.
 *
 * Creates engine_activity_periods: the per-org monthly aggregate of billable
 * engine activity (engagements + metric computations). The events an org
 * receives while its engine is paused wait in a durable queue, whose tables
 * the Queues installer creates.
 */
class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    public function load(): void
    {
        $this->createTables();
    }

    /**
     * @return array<class-string<\PHPNomad\Database\Interfaces\Table>>
     */
    protected function getTablesToInstall(): array
    {
        return [
            EngineActivityPeriodsTable::class,
        ];
    }
}

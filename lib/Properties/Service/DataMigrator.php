<?php

namespace Siren\Properties\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Properties\Service\UpgradeRoutines\BindExistingCurrenciesToEveryStore;

/**
 * Runs the properties domain's data migrations.
 *
 * The counterpart of {@see Installer}: that one creates the tables, this one
 * brings the rows in them up to what the current code expects. A platform with
 * no version gate loads it on every boot, so every routine listed here must be
 * safe to run again and cheap when there is nothing left to do.
 *
 * @see \Siren\SaaS\Application::migrate()
 */
class DataMigrator implements CanSetContainer, Loadable
{
    use HasSettableContainer;

    public function load(): void
    {
        $this->container->get(BindExistingCurrenciesToEveryStore::class)->up();
    }
}

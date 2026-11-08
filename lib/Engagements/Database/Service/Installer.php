<?php

namespace Siren\Engagements\Database\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Engagements\Core\Interfaces\TriggerTypeColumn;
use Siren\Engagements\Database\Service\Datastores\Engagement\EngagementsTable;
use Throwable;

class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    /**
     * @inheritDoc
     */
    public function load(): void
    {
        $this->createTables();
        $this->addTriggerTypeColumn();
    }

    /**
     * Adds the engagement type column to a table made by an older version.
     *
     * This runs on activation and on every version change, so it takes no
     * target version that a release could overtake. The table works without the
     * column, so nothing here is allowed to stop an update, and the daily retry
     * picks up whatever this couldn't do.
     */
    protected function addTriggerTypeColumn(): void
    {
        try {
            $this->container->get(TriggerTypeColumn::class)->add();
        } catch (Throwable) {
            // Only a failure to build the service reaches here. The retry runs again.
        }
    }

    protected function getTablesToInstall(): array
    {
        return [
            EngagementsTable::class
        ];
    }
}
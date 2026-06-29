<?php

namespace Siren\ProgramGroups\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\GroupSorterStorageRegistryInitiated;
use Siren\ProgramGroups\Core\GroupSorters\NewestBindingWins;
use Siren\ProgramGroups\Core\GroupSorters\OldestBindingWins;

/**
 * @extends CanHandle<GroupSorterStorageRegistryInitiated>
 */
class SetupCoreGroupSorters implements CanHandle
{
    public function handle(Event $event): void
    {
        if(!$event instanceof GroupSorterStorageRegistryInitiated){
            return;
        }

        $event->addSorter(NewestBindingWins::class);
        $event->addSorter(OldestBindingWins::class);
    }
}

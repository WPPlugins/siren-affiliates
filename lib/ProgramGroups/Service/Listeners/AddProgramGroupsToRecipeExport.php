<?php

namespace Siren\ProgramGroups\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastore;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastore;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\Recipes\Core\Events\RecipeExportRequested;

/**
 * Contributes the `programGroups` stanza to a recipe export.
 *
 * Each group's `programs` array references programs by the synthetic keys
 * the Programs listener emits (`program_{id}`) so re-import can resolve
 * cross-stanza IDs correctly.
 *
 * @implements CanHandle<RecipeExportRequested>
 */
class AddProgramGroupsToRecipeExport implements CanHandle
{
    public function __construct(
        protected ProgramGroupDatastore $programGroups,
        protected ProgramsProgramGroupsDatastore $programsProgramGroups,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeExportRequested || !$event->wants('programGroups')) {
            return;
        }

        try {
            if ($event->sizesOnly) {
                $event->setSize('programGroups', (int) $this->programGroups->countAndWhere([]));
                return;
            }

            /** @var list<ProgramGroup> $records */
            $records = $this->programGroups->where([]);
            $out = [];
            foreach ($records as $group) {
                $programs = [];
                try {
                    foreach ($this->programsProgramGroups->getProgramsForGroup($group->getId()) as $program) {
                        $programs[] = 'program_' . $program->getId();
                    }
                } catch (\Exception $e) {
                    $this->logger->logException($e);
                }

                $out['group_' . $group->getId()] = [
                    'name' => $group->getName(),
                    'description' => $group->getDescription(),
                    'sorter' => $group->getSorter(),
                    'programs' => $programs,
                ];
            }
            // Schema requires the stanza to be a JSON object when present.
            // Empty PHP arrays serialize as JSON arrays, so omit the stanza
            // entirely when there's nothing to emit.
            if ($out !== []) {
                $event->addStanza('programGroups', $out);
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }
}

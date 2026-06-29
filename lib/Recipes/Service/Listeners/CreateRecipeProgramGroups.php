<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastore;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastore;
use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Handler that creates program groups from a recipe payload.
 *
 * Listens for RecipeApplyRequested events and creates each program group defined
 * in the recipe payload, binding the referenced programs using their created IDs
 * from the event's accumulated results.
 *
 * @implements CanHandle<RecipeApplyRequested>
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 * @see \Siren\Recipes\Service\Listeners\CreateRecipePrograms
 */
class CreateRecipeProgramGroups implements CanHandle
{
    protected ProgramGroupDatastore $programGroupDatastore;
    protected ProgramsProgramGroupsDatastore $programsProgramGroupsDatastore;
    protected LoggerStrategy $logger;

    public function __construct(
        ProgramGroupDatastore           $programGroupDatastore,
        ProgramsProgramGroupsDatastore  $programsProgramGroupsDatastore,
        LoggerStrategy                  $logger
    ) {
        $this->programGroupDatastore = $programGroupDatastore;
        $this->programsProgramGroupsDatastore = $programsProgramGroupsDatastore;
        $this->logger = $logger;
    }

    /**
     * Handle the RecipeApplyRequested event by creating program groups.
     *
     * Creates each program group defined in the recipe payload, then binds
     * the referenced programs using their IDs from previously created programs
     * stored in the event. Program references use the recipe key (e.g., 'standard')
     * to look up the created Program model.
     *
     * @param Event $event The RecipeApplyRequested event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        if (!$event->isInBatch('programGroups')) {
            return;
        }

        $payload = $event->getPayload();

        foreach ($payload->getProgramGroups() as $key => $groupData) {
            try {
                $group = $this->programGroupDatastore->create([
                    'name' => Arr::get($groupData, 'name', ''),
                    'description' => Arr::get($groupData, 'description', ''),
                    'sorter' => Arr::get($groupData, 'sorter', 'oldestBindingWins'),
                ]);

                // Bind programs to the group using recipe keys to resolve IDs.
                // The id-by-key map covers both in-batch Program models and
                // ids hydrated from earlier batches' createdEntities.
                $programRefs = Arr::get($groupData, 'programs', []);
                if (is_array($programRefs)) {
                    foreach ($programRefs as $programKey) {
                        $programId = $event->getProgramIdForKey((string) $programKey);
                        if ($programId === null) {
                            continue;
                        }
                        try {
                            $this->programsProgramGroupsDatastore->create([
                                'groupId' => $group->getId(),
                                'programId' => $programId,
                            ]);
                        } catch (\Exception $e) {
                            $this->logger->logException($e);
                        }
                    }
                }

                $event->addCreatedProgramGroup($key, $group);
                $event->reportProgress('programGroups', 1);
            } catch (\Exception $e) {
                $this->logger->logException($e);
            }
        }
    }
}

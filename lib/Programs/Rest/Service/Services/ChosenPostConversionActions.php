<?php

namespace Siren\Programs\Rest\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategy;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider;
use Siren\Programs\Core\Models\ProgramPostConversionAction;

/**
 * The post-conversion actions a program save newly turns on, as strategies.
 *
 * A plan gate asks these, because only the actions a request adds are a
 * choice. The editor sends back every action a program already runs on each
 * save, so one that was already on is left out, and a program that moved down
 * a plan can still save its other settings.
 *
 * Reads the same `postConversionActions` field the save persists
 * ({@see \Siren\Programs\Service\Handlers\Interceptors\SaveProgramPostConversionActions}):
 * a list of `{type}` objects or bare strings. Anything else is ignored there,
 * so it is ignored here.
 */
class ChosenPostConversionActions
{
    public function __construct(
        protected PostConversionActionStrategyProvider $strategies,
        protected ProgramPostConversionActionDatastore $stored
    ) {
    }

    /**
     * @param int|null $programId The program being updated, or null on create.
     * @return array<int, PostConversionActionStrategy>
     */
    public function newlyChosen(Request $request, ?int $programId = null): array
    {
        $submitted = $request->getParam('postConversionActions');

        if (!is_array($submitted)) {
            return [];
        }

        $already = $programId === null ? [] : $this->storedTypes($programId);
        $chosen = [];

        foreach ($submitted as $entry) {
            $type = is_array($entry) ? ($entry['type'] ?? null) : $entry;

            if (!is_string($type) || $type === '' || isset($chosen[$type]) || in_array($type, $already, true)) {
                continue;
            }

            $strategy = $this->strategies->get($type);

            if ($strategy !== null) {
                $chosen[$type] = $strategy;
            }
        }

        return array_values($chosen);
    }

    /**
     * @return list<string>
     */
    protected function storedTypes(int $programId): array
    {
        try {
            return array_values(array_map(
                static fn(ProgramPostConversionAction $row): string => $row->getActionType(),
                $this->stored->getActionsForProgram($programId)
            ));
        } catch (DatastoreErrorException $e) {
            // The save answers for a broken datastore. Treating every action
            // as new keeps the gate closed rather than open.
            return [];
        }
    }
}

<?php

namespace Siren\Programs\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;

/**
 * Persists `postConversionActions` on program create/update — the REST write side of the
 * post-conversion-action binding. Read side is the `postConversionActions` resolver in
 * {@see \Siren\Programs\Core\Listeners\RegisterCoreProgramResolvers}; recipe import has its
 * own write path in {@see \Siren\Recipes\Service\Listeners\CreateRecipePrograms::applyPostConversionActions}.
 *
 * Field shape mirrors the read resolver and the recipe: a list of `{type: string}` objects
 * (bare strings are also accepted). Semantics mirror
 * {@see \Siren\Plus\Core\Opportunities\Handlers\Interceptors\SaveCustomerCollaboratorsOnOpportunity}:
 * - absent → no-op (existing bindings untouched)
 * - present array → authoritative set: delete-then-create the junction rows
 * - present non-array → ignored and logged (preserve existing rather than wipe on garbage)
 *
 * Only action types currently registered in the {@see PostConversionActionStrategyProvider}
 * are persisted; unknown/unavailable types are dropped with a warning. This is what tier-gates
 * the binding — on a build where no strategy is registered (Lite/Essentials), the registry is
 * empty so nothing persists, matching the runtime dispatcher's skip-unregistered contract.
 *
 * It acts only when ProgramActionEvent::isSingleSave() is true: a Create or
 * an Update that ProgramBulkAction did not raise. A read, a delete or a bulk
 * action carrying `postConversionActions` writes nothing. Today it checks no action, so a GET or a DELETE carrying `postConversionActions` rewrites the program's actions, a bug on `main` as well.
 *
 * @implements CanHandle<ProgramActionEvent>
 */
class SaveProgramPostConversionActions implements CanHandle
{
    public const FIELD = 'postConversionActions';

    public function __construct(
        protected ProgramPostConversionActionDatastore $actions,
        protected PostConversionActionStrategyProvider $provider,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ProgramActionEvent) {
            return;
        }

        if (!$event->isSingleSave()) {
            return;
        }

        $request = $event->getRequest();

        if (!$request->hasParam(self::FIELD)) {
            return;
        }

        $submitted = $request->getParam(self::FIELD);

        if (!is_array($submitted)) {
            $this->logger->warning(
                'postConversionActions submitted as non-array; ignoring to preserve existing bindings.'
            );
            return;
        }

        $programId = $event->getProgramId();
        $available = $this->provider->getKeys();

        // Dedupe + validate against the registered strategies. Keyed by type so a repeated
        // entry collapses to one row.
        $types = [];
        foreach ($submitted as $entry) {
            $type = $this->extractType($entry);
            if ($type === null) {
                continue;
            }
            if (!in_array($type, $available, true)) {
                $this->logger->warning(sprintf(
                    'Dropping unavailable post-conversion action "%s" on program %d.',
                    $type,
                    $programId
                ));
                continue;
            }
            $types[$type] = true;
        }

        try {
            $this->actions->deleteWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ]);

            foreach (array_keys($types) as $type) {
                $this->actions->create([
                    'programId' => $programId,
                    'actionType' => $type,
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Accepts both the `{type: string}` object shape (read-resolver / recipe round-trip) and a
     * bare string. Returns a non-empty type string or null.
     *
     * @param mixed $entry
     */
    protected function extractType($entry): ?string
    {
        if (is_string($entry)) {
            return $entry !== '' ? $entry : null;
        }

        if (is_array($entry) && isset($entry['type']) && is_string($entry['type']) && $entry['type'] !== '') {
            return $entry['type'];
        }

        return null;
    }
}

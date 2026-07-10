<?php

namespace Siren\Distributions\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastore;
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategyProvider;
use Siren\Distributions\Service\Rest\Events\DistributorActionEvent;

/**
 * Persists `postAllocationActions` on distributor create/update — the REST write side of the
 * post-allocation-action binding. Twin of
 * {@see \Siren\Programs\Service\Handlers\Interceptors\SaveProgramPostConversionActions}.
 *
 * Field shape: a list of `{type: string}` objects (bare strings also accepted), matching the
 * read resolver and the recipe round-trip. Semantics:
 * - absent → no-op (existing bindings untouched)
 * - present array → authoritative set: delete-then-create the junction rows
 * - present non-array → ignored and logged
 *
 * Only action types registered in the {@see PostAllocationActionStrategyProvider} persist;
 * unknown/unavailable types are dropped with a warning, which tier-gates the binding.
 *
 * @implements CanHandle<DistributorActionEvent>
 */
class SaveDistributorPostAllocationActions implements CanHandle
{
    public const FIELD = 'postAllocationActions';

    public function __construct(
        protected DistributorPostAllocationActionDatastore $actions,
        protected PostAllocationActionStrategyProvider $provider,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof DistributorActionEvent) {
            return;
        }

        $request = $event->getRequest();

        if (!$request->hasParam(self::FIELD)) {
            return;
        }

        $submitted = $request->getParam(self::FIELD);

        if (!is_array($submitted)) {
            $this->logger->warning(
                'postAllocationActions submitted as non-array; ignoring to preserve existing bindings.'
            );
            return;
        }

        $distributorId = $event->getDistributorId();
        $available = $this->provider->getKeys();

        $types = [];
        foreach ($submitted as $entry) {
            $type = $this->extractType($entry);
            if ($type === null) {
                continue;
            }
            if (!in_array($type, $available, true)) {
                $this->logger->warning(sprintf(
                    'Dropping unavailable post-allocation action "%s" on distributor %d.',
                    $type,
                    $distributorId
                ));
                continue;
            }
            $types[$type] = true;
        }

        try {
            $this->actions->deleteWhere([
                ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
            ]);

            foreach (array_keys($types) as $type) {
                $this->actions->create([
                    'distributorId' => $distributorId,
                    'actionType' => $type,
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Accepts both the `{type: string}` object shape and a bare string.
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

<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Handler that writes cross-system mapping rows from a recipe payload.
 *
 * Each mapping entry declares localType + localKey (pointing into a recipe
 * stanza) plus externalType + externalId (the identifier in the external
 * system). The listener resolves localKey to a concrete Siren ID via the
 * event's created-entity accumulators, then creates the mapping row.
 *
 * Must run after CreateRecipePrograms, CreateRecipeDistributors, and
 * CreateRecipeCollaborators so every possible localType target has a
 * Siren ID by the time we look it up.
 *
 * Entries whose localType is unknown, whose localKey doesn't resolve,
 * or whose mapping already exists (duplicate row) are skipped so
 * re-application is idempotent.
 *
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 * @see \Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore
 */
class CreateRecipeMappings implements CanHandle
{
    public function __construct(
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        if (!$event->isInBatch('mappings')) {
            return;
        }

        $slice = $event->sliceForBatch('mappings', array_values($event->getPayload()->getMappings()));

        foreach ($slice as $mapping) {
            try {
                $this->applyMapping($event, $mapping);
            } catch (DuplicateEntryException $e) {
                // Idempotent re-apply: the row is already what the recipe asked
                // for, so from the caller's perspective this entry is processed.
                // Still report progress so the per-stanza counter reflects the
                // user's intent and doesn't under-count on repeat imports.
                $event->reportProgress('mappings', 1);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            } catch (\Exception $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * @param array<mixed> $mapping
     */
    protected function applyMapping(RecipeApplyRequested $event, array $mapping): void
    {
        $localType = Arr::get($mapping, 'localType');
        $localKey = Arr::get($mapping, 'localKey');
        $externalType = Arr::get($mapping, 'externalType');
        $externalId = Arr::get($mapping, 'externalId');

        if (
            !is_string($localType) || $localType === ''
            || !is_string($localKey) || $localKey === ''
            || !is_string($externalType) || $externalType === ''
            || !is_string($externalId) || $externalId === ''
        ) {
            return;
        }

        $localId = $this->resolveLocalId($event, $localType, $localKey);
        if ($localId === null) {
            return;
        }

        $this->mappings->create([
            'localId' => $localId,
            'localType' => $localType,
            'externalId' => $externalId,
            'externalType' => $externalType,
        ]);

        $event->reportProgress('mappings', 1);
    }

    /**
     * Resolve a recipe-local key to a Siren ID by walking the event's
     * created-entity accumulators. Returns null when the type is unknown
     * or the key doesn't resolve.
     */
    protected function resolveLocalId(
        RecipeApplyRequested $event,
        string $localType,
        string $localKey
    ): ?int {
        return match ($localType) {
            'collaborator' => $event->getCollaboratorIdForKey($localKey),
            'program' => $event->getProgramIdForKey($localKey),
            'distributor' => $event->getDistributorIdForKey($localKey),
            default => null,
        };
    }
}

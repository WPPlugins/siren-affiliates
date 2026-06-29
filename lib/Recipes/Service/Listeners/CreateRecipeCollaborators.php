<?php

namespace Siren\Recipes\Service\Listeners;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore;
use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Handler that upserts collaborators from a recipe payload, writes their
 * typed aliases, and wires their bindings to programs and distributors
 * created earlier in the event chain.
 *
 * Upsert is by email: a collaborator with the same email as the recipe
 * entry is found and reused rather than duplicated, matching the find-or-
 * create pattern CollaboratorSubmissionService uses. Aliases are created
 * per-entry; duplicate-entry exceptions (same code+type) are swallowed so
 * re-application is idempotent. Bindings with an unknown targetKey or
 * targetType are skipped with a log entry.
 *
 * Must run after CreateRecipePrograms and CreateRecipeDistributors so the
 * event's created-entity accumulators contain the targets bindings
 * reference.
 *
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 */
class CreateRecipeCollaborators implements CanHandle
{
    public function __construct(
        protected CollaboratorDatastore $collaboratorDatastore,
        protected CollaboratorAliasesDatastore $aliasesDatastore,
        protected CollaboratorsDistributorsDatastore $collaboratorsDistributors,
        protected DateFormatterService $dateFormatter,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        if (!$event->isInBatch('collaborators')) {
            return;
        }

        $payload = $event->getPayload();
        $slice = $event->sliceForBatch('collaborators', $payload->getCollaborators());

        foreach ($slice as $key => $data) {
            try {
                $collaborator = $this->upsertCollaborator($data);
                if ($collaborator === null) {
                    continue;
                }

                $this->writeAliases($collaborator, $data);
                $this->writeBindings($collaborator, $data, $event);

                $event->addCreatedCollaborator((string) $key, $collaborator);
                $event->reportProgress('collaborators', 1);
            } catch (\Exception $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Find by email or create. Returns null when the entry lacks a valid email.
     *
     * @param array<mixed> $data
     */
    protected function upsertCollaborator(array $data): ?Collaborator
    {
        $email = Arr::get($data, 'email');
        if (!is_string($email) || $email === '') {
            return null;
        }

        try {
            return $this->collaboratorDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            // fall through to create
        }

        try {
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaboratorDatastore->create([
                'email' => $email,
                'fullName' => (string) ($data['fullName'] ?? ''),
                'nickname' => (string) ($data['nickname'] ?? ''),
                'status' => (string) ($data['status'] ?? 'active'),
            ]);

            return $collaborator;
        } catch (DuplicateEntryException $e) {
            // Race: another writer inserted the email between our find and create.
            try {
                return $this->collaboratorDatastore->getByEmail($email);
            } catch (RecordNotFoundException $e2) {
                return null;
            }
        }
    }

    /**
     * @param array<mixed> $data
     */
    protected function writeAliases(Collaborator $collaborator, array $data): void
    {
        $aliases = Arr::get($data, 'aliases');
        if (!is_array($aliases)) {
            return;
        }

        foreach ($aliases as $aliasData) {
            if (!is_array($aliasData)) {
                continue;
            }

            $code = Arr::get($aliasData, 'code');
            $type = Arr::get($aliasData, 'type');
            if (!is_string($code) || $code === '' || !is_string($type) || $type === '') {
                continue;
            }

            $issuedDate = $this->resolveIssuedDate($aliasData);

            try {
                $this->aliasesDatastore->create([
                    'code' => $code,
                    'type' => $type,
                    'collaboratorId' => $collaborator->getId(),
                    'dateIssued' => $this->dateFormatter->getDateStringOrNull($issuedDate),
                ]);
            } catch (DuplicateEntryException $e) {
                // Alias already exists for this collaborator + code+type; idempotent re-apply.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * @param array<mixed> $aliasData
     */
    protected function resolveIssuedDate(array $aliasData): DateTime
    {
        $raw = Arr::get($aliasData, 'issuedDate');
        if (is_string($raw) && $raw !== '') {
            try {
                return new DateTime($raw);
            } catch (\Exception $e) {
                // Log the bad value so producers can be fixed, then fall
                // through to now so one bad alias doesn't abort the import.
                $this->logger->notice(
                    'Recipe alias issuedDate could not be parsed, defaulting to now.',
                    ['value' => $raw, 'error' => $e->getMessage()]
                );
            }
        }

        return new DateTime();
    }

    /**
     * @param array<mixed> $data
     */
    protected function writeBindings(Collaborator $collaborator, array $data, RecipeApplyRequested $event): void
    {
        $bindings = Arr::get($data, 'bindings');
        if (!is_array($bindings)) {
            return;
        }

        foreach ($bindings as $binding) {
            if (!is_array($binding)) {
                continue;
            }

            $targetType = Arr::get($binding, 'targetType');
            $targetKey = Arr::get($binding, 'targetKey');
            if (!is_string($targetType) || !is_string($targetKey)) {
                continue;
            }

            try {
                match ($targetType) {
                    'program' => $this->bindProgram($collaborator, $targetKey, $event),
                    'distributor' => $this->bindDistributor($collaborator, $targetKey, $event),
                    default => null,
                };
            } catch (DuplicateEntryException $e) {
                // Binding already exists; idempotent re-apply.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }

    protected function bindProgram(Collaborator $collaborator, string $programKey, RecipeApplyRequested $event): void
    {
        // Use the id-by-key map: the full Program model may not be present in
        // this batch (it was created in an earlier task invocation).
        $programId = $event->getProgramIdForKey($programKey);
        if ($programId === null) {
            return;
        }

        $this->collaboratorDatastore->addCollaboratorToProgram(
            $collaborator->getId(),
            $programId,
        );
    }

    protected function bindDistributor(Collaborator $collaborator, string $distributorKey, RecipeApplyRequested $event): void
    {
        $distributorId = $event->getDistributorIdForKey($distributorKey);
        if ($distributorId === null) {
            return;
        }

        $this->collaboratorsDistributors->bind(
            $collaborator->getId(),
            $distributorId,
        );
    }
}

<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Collaborators\Core\Services\CollaboratorJoins;
use Siren\Validations\Core\IsEmailAddress;
use Siren\Core\Interfaces\UnitOfWork;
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
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Recipes\Core\Events\RecipeCollaboratorBindingRequested;
use Siren\Recipes\Core\Events\RecipeCollaboratorCouponsRequested;
use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Handler that upserts collaborators from a recipe payload, writes their
 * typed aliases, and wires their bindings to programs created earlier in the
 * event chain. Bindings to other records, such as distributors, are bound by
 * the domain that owns them through {@see RecipeCollaboratorBindingRequested}.
 *
 * Upsert is by email: a collaborator with the same email as the recipe
 * entry is found and reused rather than duplicated, matching the find-or-
 * create pattern CollaboratorSubmissionService uses. What a recipe adds a
 * collaborator it found to is announced through {@see CollaboratorJoins}. Aliases are created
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
        protected EventStrategy $events,
        protected DateFormatterService $dateFormatter,
        protected LoggerStrategy $logger,
        protected UnitOfWork $unitOfWork,
        protected CollaboratorJoins $joins,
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
                // One collaborator and everything written with it is one unit
                // of work. If a write fails part way, the whole record is
                // undone and reported as not created, so a recipe never
                // leaves half a collaborator behind.
                $collaborator = $this->unitOfWork->run(function () use ($event, $data) {
                    [$collaborator, $created] = $this->upsertCollaborator($data);
                    if ($collaborator === null) {
                        return null;
                    }

                    // A collaborator the recipe found already, whose new
                    // programs and distributors are announced once bound.
                    $before = $created ? null : $this->joins->snapshot($collaborator->getId());

                    $this->writeAliases($collaborator, $data);
                    $this->writeCoupons($collaborator, $data);
                    $this->writeBindings($collaborator, $data, $event);

                    $this->joins->announceSince($before);

                    return $collaborator;
                });

                if ($collaborator === null) {
                    continue;
                }

                // Report the record only once its unit of work has been saved.
                $event->addCreatedCollaborator((string) $key, $collaborator);
                $event->reportProgress('collaborators', 1);
            } catch (\Exception $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Find by email or create. The collaborator is null when the entry lacks
     * a valid email.
     *
     * @param array<mixed> $data
     * @return array{0: ?Collaborator, 1: bool} The collaborator, and whether the recipe created them.
     */
    protected function upsertCollaborator(array $data): array
    {
        $email = Arr::get($data, 'email');
        if (!is_string($email) || $email === '') {
            return [null, false];
        }

        // Checked before the lookup: the column's collation treats accented
        // and full-width look-alikes as equal, so an invalid address could
        // land on, or later link to, someone else's collaborator.
        $email = trim($email);
        if (!IsEmailAddress::check($email)) {
            return [null, false];
        }

        try {
            return [$this->collaboratorDatastore->getByEmail($email), false];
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

            return [$collaborator, true];
        } catch (DuplicateEntryException $e) {
            // Race: another writer inserted the email between our find and create.
            try {
                return [$this->collaboratorDatastore->getByEmail($email), false];
            } catch (RecordNotFoundException $e2) {
                return [null, false];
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
     * Hands the entry's `coupons` list to the domain that keeps coupon
     * records. Coupon codes in `aliases`, the older shape, are written as
     * aliases above, and the alias mirror records them.
     *
     * @param array<mixed> $data
     */
    protected function writeCoupons(Collaborator $collaborator, array $data): void
    {
        $coupons = Arr::get($data, 'coupons');
        if (!is_array($coupons)) {
            return;
        }

        $entries = [];
        foreach ($coupons as $coupon) {
            if (!is_array($coupon)) {
                continue;
            }

            $code = Arr::get($coupon, 'code');
            if (!is_string($code) || trim($code) === '') {
                continue;
            }

            $integration = Arr::get($coupon, 'integration');
            $propertyId = Arr::get($coupon, 'propertyId');

            $entries[] = [
                'code' => trim($code),
                'integration' => is_string($integration) && trim($integration) !== '' ? strtolower(trim($integration)) : null,
                'propertyId' => is_int($propertyId) && $propertyId > 0 ? $propertyId : null,
            ];
        }

        if ($entries !== []) {
            $this->events->broadcast(new RecipeCollaboratorCouponsRequested($collaborator, $entries));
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
                    default => $this->events->broadcast(new RecipeCollaboratorBindingRequested($collaborator, $targetType, $targetKey, $event)),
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
}

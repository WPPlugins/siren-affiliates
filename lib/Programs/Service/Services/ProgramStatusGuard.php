<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Exceptions\ProgramNotReadyException;
use Siren\Programs\Core\Exceptions\ProgramStatusNotAllowedException;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramStatusRead;
use Siren\Programs\Core\Services\ProgramStatusTransitions;

/**
 * The one place that decides whether a save may write a program's status and
 * settings. Six writers call it before writing. Five reach it through
 * ProgramSaveService, which asks it inside the program and group locks and
 * before any unit of work opens: CreateNewProgram and UpdateProgram through
 * ProgramReadyForLiveMiddleware::check() (see ProgramReadyForLiveGuard),
 * DeleteProgram and ProgramBulkAction for each program they move, and
 * RecipeDraftGoLive for each recipe draft it takes live. CreateRecipePrograms
 * asks it itself for each recipe program. Three writers from
 * before drafts skip it and write a status with a plain update():
 * OnboardingGoLive::activate(), ProgramsInUnknownCurrencies and
 * DeleteCustomCurrency.
 *
 * It reads the stored status (none for a new program) and the `notYetLive`
 * mark, asks ProgramStatusTransitions whether the move is allowed and whether
 * it needs readiness, and when it does, asks ProgramReadinessService what is
 * missing. A request with no `status` keeps the stored one. A request
 * "changes settings" when it sends any field besides `id`, `status` and
 * `setupProgress`. A save that makes a program `active` passes readiness even
 * when it sends only the status.
 *
 * For a stored program ProgramSaveService asks while holding it
 * (ProgramSaveLock) and writes before letting go, so no other save can change what this read
 * between the read and the write. The read comes back as a ProgramStatusRead
 * for ProgramStatusWriter::write(), which also writes only while the program
 * still holds the status read.
 */
class ProgramStatusGuard
{
    public function __construct(
        protected ProgramDatastore $programs,
        protected ProgramGoLiveRecord $goLive,
        protected ProgramStatusTransitions $transitions,
        protected ProgramReadinessService $readiness,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Refuses a save that may not happen. When it may, returns what it read
     * about the stored program, for ProgramStatusWriter::write(), or null for a create.
     *
     * @param int|null $programId The stored program, or null for a create.
     * @param array<string, mixed> $params The request's parameters, or a recipe program in the same shape.
     * @throws ProgramStatusNotAllowedException When the status move is not allowed.
     * @throws ProgramNotReadyException When the save needs readiness and something is missing.
     * @throws RecordNotFoundException When `$programId` names no program.
     * @throws DatastoreErrorException When the program, its mark or what readiness reads can't be read. Logged with the program id first. Never answered as allowed.
     */
    public function assertCanSave(?int $programId, array $params): ?ProgramStatusRead
    {
        $stored = null;
        $everLive = false;

        if ($programId !== null) {
            [$stored, $everLive] = $this->readStored($programId);
        }

        $requested = $params['status'] ?? null;
        $to = is_string($requested) && $requested !== '' ? $requested : ($stored ?? ProgramStatusTransitions::ACTIVE);

        // A save that leaves the status alone moves nothing, so only a change is held to the rules.
        if ($to !== $stored && !in_array($to, $this->transitions->allowedTargets($stored, $everLive), true)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the two values are program status names, and the REST middleware answers the exception as a JSON error, never as HTML.
            throw new ProgramStatusNotAllowedException($stored, $to);
        }

        if ($this->transitions->needsReadiness($stored, $to, $everLive, $this->changesSettings($params))) {
            $missing = $this->readiness->missingForLive($programId, $params);

            if ($missing !== []) {
                /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new ProgramNotReadyException($missing);
            }
        }

        return $stored === null ? null : new ProgramStatusRead($stored, $everLive);
    }

    /**
     * Whether the save sends a field besides `id`, `status` and `setupProgress`.
     *
     * @param array<string, mixed> $params
     */
    protected function changesSettings(array $params): bool
    {
        return array_diff(array_keys($params), ['id', 'status', 'setupProgress']) !== [];
    }

    /**
     * The stored status and whether the program has gone live by it and its mark.
     *
     * @return array{0: string, 1: bool}
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function readStored(int $programId): array
    {
        try {
            $program = $this->programs->find($programId);

            if (!$program instanceof Program) {
                throw new DatastoreErrorException('The program datastore returned something that is not a program.');
            }

            $status = $program->getStatus();

            // Only the trash needs the mark, so a program that is not in it can be saved while its mark can't be read.
            $marked = $status === ProgramStatusTransitions::DELETED && $this->goLive->isMarkedNotYetLive($programId);

            return [$status, $this->transitions->everLive($status, $marked)];
        } catch (RecordNotFoundException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf('Could not read program %d to check its status.', $programId), ['programId' => $programId]);

            throw $e;
        }
    }

    /**
     * The status a restore from the trash gives this program, for
     * ProgramBulkAction's `restore` through StatusBulkActionService.
     *
     * @throws DatastoreErrorException When the mark can't be read.
     */
    public function restoreTargetFor(int $programId): string
    {
        [, $everLive] = $this->readStored($programId);

        return $this->transitions->restoreTarget($everLive);
    }
}

<?php

namespace Siren\Core\Service\Services;

use InvalidArgumentException;
use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Core\Core\Exceptions\BulkDeleteInterruptedException;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Models\DeletionBlocker;
use Siren\Core\Core\Models\PermanentDeletePolicy;
use Siren\Core\Core\Services\DeletionGuardService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Throwable;

/**
 * Runs the common "bulk action over a set of ids" operation shared by every
 * `*BulkAction` REST controller: hard-delete a set of records, or write a status
 * value derived from the action name, tolerating per-record failures.
 *
 * Every bulk controller had its own copy of this loop (iterate ids, branch
 * delete-vs-status, try/catch, count affected). Centralizing it keeps the
 * behavior identical across resources and testable in one place, leaving each
 * controller to declare only its own action→status and action→auth maps.
 *
 * Resource-specific side effects may be supplied as an after-write callback.
 * More involved transitions and junction-table changes remain in the resource's
 * own domain service.
 */
class StatusBulkActionService
{
    /** What a person reads when a record could not be read or deleted. */
    public const TRY_AGAIN = 'Siren could not reach its database for it. Try again in a minute.';

    protected LoggerStrategy $logger;
    protected DeletionGuardService $deletionGuard;

    public function __construct(LoggerStrategy $logger, DeletionGuardService $deletionGuard)
    {
        $this->logger = $logger;
        $this->deletionGuard = $deletionGuard;
    }

    /**
     * Applies a bulk action to the given ids.
     *
     * When $action is one of $deleteActions the records are permanently deleted;
     * otherwise the value mapped in $actionStatusMap is written to `status`. An
     * action in neither is a no-op (validation upstream should prevent it).
     *
     * Missing records are skipped silently; datastore errors are logged and the
     * remaining records still processed, so a partially-valid batch reports the
     * number of records actually changed.
     *
     * A permanent delete is all or nothing when a policy is given. Every
     * record is checked first, and if one of them is not in the trash or still
     * has something attached, nothing is deleted and the refusal says why. A
     * half-finished batch would leave the caller guessing which records went.
     * A record's own delete can still refuse after earlier ones are gone, and
     * then the refusal names which went, which was refused and which were not
     * tried.
     *
     * @param array<int|string>   $ids
     * @param array<string,string> $actionStatusMap action name => status value
     * @param string[]            $deleteActions   action names that hard-delete
     * @param PermanentDeletePolicy|null $policy   rules a permanent delete must satisfy
     * @param callable(int,string,?string):void|null $afterStatusWrite runs after each successful status write,
     *                                                         with the status the record held before
     * @param callable(int):string|null $restoreStatusFor For `restore` under a trash-requiring policy only:
     *        given a trashed record's id, the status to restore it to, in place of the mapped one.
     *        Programs pass ProgramStatusGuard::restoreTargetFor, so a program that went live comes
     *        back `inactive` and one that never did comes back `draft`. A record whose callback
     *        throws DatastoreErrorException is logged and skipped, like a failed write.
     * @param callable(int,string):bool|null $writeStatus Writes one record's new status in place of
     *        the plain `update($id, ['status' => $status])`, for every status action, `restore`
     *        included, and is given the status after `$restoreStatusFor` chose it. It returns
     *        whether it wrote. False skips the record: it is not counted and `$afterStatusWrite`
     *        does not run. Programs pass a callback that holds the program (ProgramSaveLock),
     *        asks ProgramStatusGuard and calls ProgramStatusWriter::write() with the guard's
     *        read, so the status and the program's `notYetLive` mark change in one unit of work
     *        and no other save can change what the guard read before the write. The callback
     *        takes the lock outside any unit of work, so this method must not run inside one
     *        when it is given. RecordNotFoundException and DatastoreErrorException from it are
     *        handled as from the plain write.
     * @return int Number of records changed.
     * @throws DeletionBlockedException When the policy refuses the permanent delete, or its check cannot read a record.
     * @throws BulkDeleteInterruptedException When a record's own delete is refused after earlier ones were deleted,
     *                                        or any record's delete meets a datastore error.
     */
    public function apply(
        DatastoreHasPrimaryKey $datastore,
        string $action,
        array $ids,
        array $actionStatusMap,
        array $deleteActions = ['permanent_delete'],
        ?PermanentDeletePolicy $policy = null,
        ?callable $afterStatusWrite = null,
        ?callable $restoreStatusFor = null,
        ?callable $writeStatus = null
    ): int {
        if (in_array($action, $deleteActions, true)) {
            if ($policy !== null) {
                // The check already loaded every record, so only the ones it
                // found are deleted and none is read a second time.
                $found = $this->assertPermanentlyDeletable($datastore, $ids, $policy);

                return $this->deleteFound($datastore, $found);
            }

            // delete() is idempotent — it does not raise for a missing row — so a
            // bare delete loop would count nonexistent ids as "affected". find()
            // first: a missing id throws RecordNotFoundException and is skipped,
            // keeping `affected` equal to the rows actually deleted.
            return $this->each($ids, static function (int $id) use ($datastore): void {
                $datastore->find($id);
                $datastore->delete($id);
            });
        }

        $status = $actionStatusMap[$action] ?? null;
        if ($status === null) {
            return 0;
        }

        if ($action === 'restore' && $policy !== null && $policy->requiresTrash()) {
            return $this->restoreTrashed($datastore, $ids, $status, $policy->getTrashedStatuses(), $afterStatusWrite, $restoreStatusFor, $writeStatus);
        }

        $affected = 0;

        $this->each($ids, function (int $id) use ($datastore, $status, $afterStatusWrite, $writeStatus, &$affected): void {
            // Read the status first, only when someone wants to hear about the change.
            $previous = $afterStatusWrite !== null ? $this->statusBefore($datastore, $id) : null;

            if (!$this->writeStatusOf($datastore, $id, $status, $writeStatus)) {
                return;
            }

            $affected++;

            if ($afterStatusWrite !== null) {
                $afterStatusWrite($id, $status, $previous);
            }
        });

        return $affected;
    }

    /**
     * Restores only records that are currently in the trash.
     *
     * @param array<int|string> $ids
     * @param string[] $trashedStatuses
     * @param callable(int,string,?string):void|null $afterStatusWrite runs after each successful status write
     * @param callable(int):string|null $restoreStatusFor the status to restore one record to, in place of $status
     * @param callable(int,string):bool|null $writeStatus writes one record's status, see apply()
     */
    private function restoreTrashed(
        DatastoreHasPrimaryKey $datastore,
        array $ids,
        string $status,
        array $trashedStatuses,
        ?callable $afterStatusWrite = null,
        ?callable $restoreStatusFor = null,
        ?callable $writeStatus = null
    ): int {
        $affected = 0;

        foreach ($ids as $id) {
            try {
                $record = $datastore->find((int) $id);

                if (!in_array($this->statusOf($record), $trashedStatuses, true)) {
                    continue;
                }

                $target = $restoreStatusFor !== null ? $restoreStatusFor((int) $id) : $status;

                if (!$this->writeStatusOf($datastore, (int) $id, $target, $writeStatus)) {
                    continue;
                }

                if ($afterStatusWrite !== null) {
                    $afterStatusWrite((int) $id, $target, $this->statusOf($record));
                }

                $affected++;
            } catch (RecordNotFoundException $e) {
                // Skip records that no longer exist.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $affected;
    }

    /**
     * Writes one record's status, through the caller's callback when it gave one.
     *
     * @param callable(int,string):bool|null $writeStatus
     * @return bool Whether the status was written.
     */
    private function writeStatusOf(DatastoreHasPrimaryKey $datastore, int $id, string $status, ?callable $writeStatus): bool
    {
        if ($writeStatus !== null) {
            return (bool) $writeStatus($id, $status);
        }

        $datastore->update($id, ['status' => $status]);

        return true;
    }

    /**
     * Checks every record against the policy before anything is deleted.
     *
     * @param array<int|string> $ids
     * @return array<int, string> The ids that exist and may be deleted, each with the name a person knows it by.
     * @throws DeletionBlockedException
     */
    private function assertPermanentlyDeletable(DatastoreHasPrimaryKey $datastore, array $ids, PermanentDeletePolicy $policy): array
    {
        $found = [];
        $notTrashed = [];
        $blocked = [];
        $blockers = [];

        foreach ($ids as $id) {
            try {
                $record = $datastore->find((int) $id);
            } catch (RecordNotFoundException $e) {
                continue;
            } catch (DatastoreErrorException $e) {
                // A record the check cannot read is not dropped from the
                // list. Nothing has been deleted yet, so the whole list stays.
                $this->logger->logException($e, 'A record in a bulk permanent delete could not be read, so nothing was deleted.', ['id' => (int) $id]);

                throw new DeletionBlockedException(\esc_html(sprintf('Nothing was deleted. Siren could not read #%d just now. %s', (int) $id, self::TRY_AGAIN)));
            }

            $label = $this->labelFor($record, (int) $id);
            $found[(int) $id] = $label;

            if ($policy->requiresTrash() && !in_array($this->statusOf($record), $policy->getTrashedStatuses(), true)) {
                $notTrashed[] = $label;
                continue;
            }

            if ($policy->getGuardedType() !== null) {
                $attached = $this->deletionGuard->getBlockers($policy->getGuardedType(), (int) $id);

                if ($attached !== []) {
                    $phrases = array_map(fn(DeletionBlocker $blocker) => $blocker->describe(), $attached);
                    $blocked[] = $label . ' still has ' . $this->deletionGuard->joinPhrases($phrases) . '.';
                    $blockers = array_merge($blockers, $attached);
                }
            }
        }

        if ($notTrashed !== []) {
            throw new DeletionBlockedException(\esc_html(sprintf(
                'Nothing was deleted. Move %s to the trash before deleting permanently: %s.',
                count($notTrashed) === 1 ? 'this ' . $policy->getNoun() : 'these ' . $policy->getNoun() . 's',
                implode(', ', $notTrashed)
            )));
        }

        if ($blocked !== []) {
            throw new DeletionBlockedException(
                \esc_html('Nothing was deleted. ' . implode(' ', $blocked) . ' Settle or cancel them first.'),
                $blockers /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            );
        }

        return $found;
    }

    /**
     * Deletes each record in turn. A refusal stops the run, because the same
     * refusal, such as a busy lock, would meet every record after it, and is
     * reported with what was deleted before it. A datastore error stops it
     * the same way, logged with the record's id and name, so the answer never
     * counts fewer records than were asked for without saying which. The
     * error's own text stays in the log and the person reads TRY_AGAIN.
     *
     * @param array<int, string> $found Id to name.
     * @throws BulkDeleteInterruptedException When a delete is refused after earlier ones succeeded, or meets a datastore error.
     */
    private function deleteFound(DatastoreHasPrimaryKey $datastore, array $found): int
    {
        $deleted = [];

        foreach ($found as $id => $label) {
            try {
                $datastore->delete($id);
                $deleted[] = $label;
            } catch (Throwable $e) {
                // A missing record is skipped. A refusal, which is an
                // InvalidArgumentException, and a datastore error both stop
                // the run. Anything else is not ours to handle.
                if ($e instanceof RecordNotFoundException) {
                    continue;
                }

                $later = array_values(array_slice($found, array_search($id, array_keys($found), true) + 1, null, true));

                if ($e instanceof DatastoreErrorException) {
                    $this->logger->logException($e, 'A record in a bulk permanent delete could not be deleted, so the run stopped.', ['id' => $id, 'label' => $label]);

                    /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new BulkDeleteInterruptedException($deleted, $label, $later, new InvalidArgumentException(self::TRY_AGAIN, 0, $e));
                }

                if (!$e instanceof InvalidArgumentException) {
                    throw $e;
                }

                if ($deleted === []) {
                    throw $e;
                }

                $this->logger->warning('A bulk permanent delete stopped partway because a record was refused.', [
                    'deleted' => $deleted,
                    'refused' => $label,
                    'untouched' => $later,
                ]);

                /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new BulkDeleteInterruptedException($deleted, $label, $later, $e);
            }
        }

        return count($deleted);
    }

    /**
     * A name a person would recognise the record by, falling back to its id.
     */
    private function labelFor(object $record, int $id): string
    {
        if ($record instanceof Collaborator) {
            return CollaboratorDisplayName::forMerchant($record);
        }

        foreach (['getFullName', 'getName'] as $getter) {
            if (method_exists($record, $getter)) {
                $name = trim((string) $record->$getter());

                if ($name !== '') {
                    return $name;
                }
            }
        }

        return '#' . $id;
    }

    /**
     * The status a record holds now, or null when it cannot be read. The write
     * that follows reports a missing record or a datastore failure itself.
     */
    private function statusBefore(DatastoreHasPrimaryKey $datastore, int $id): ?string
    {
        try {
            return $this->statusOf($datastore->find($id));
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return null;
        }
    }

    private function statusOf(object $record): ?string
    {
        return method_exists($record, 'getStatus') ? $record->getStatus() : null;
    }

    /**
     * Runs $op against each id, counting successes and swallowing per-record
     * failures the same way for every caller.
     *
     * @param array<int|string> $ids
     * @param callable(int):void $op
     */
    private function each(array $ids, callable $op): int
    {
        $affected = 0;
        foreach ($ids as $id) {
            try {
                $op((int) $id);
                $affected++;
            } catch (RecordNotFoundException $e) {
                // Skip records that no longer exist.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $affected;
    }
}

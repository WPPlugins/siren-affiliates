<?php

namespace Siren\Core\Service\Services;

use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Models\DeletionBlocker;
use Siren\Core\Core\Models\PermanentDeletePolicy;
use Siren\Core\Core\Services\DeletionGuardService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;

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
     *
     * @param array<int|string>   $ids
     * @param array<string,string> $actionStatusMap action name => status value
     * @param string[]            $deleteActions   action names that hard-delete
     * @param PermanentDeletePolicy|null $policy   rules a permanent delete must satisfy
     * @param callable(int,string,?string):void|null $afterStatusWrite runs after each successful status write,
     *                                                         with the status the record held before
     * @return int Number of records changed.
     * @throws DeletionBlockedException When the policy refuses the permanent delete.
     */
    public function apply(
        DatastoreHasPrimaryKey $datastore,
        string $action,
        array $ids,
        array $actionStatusMap,
        array $deleteActions = ['permanent_delete'],
        ?PermanentDeletePolicy $policy = null,
        ?callable $afterStatusWrite = null
    ): int {
        if (in_array($action, $deleteActions, true)) {
            if ($policy !== null) {
                // The check already loaded every record, so only the ones it
                // found are deleted and none is read a second time.
                $found = $this->assertPermanentlyDeletable($datastore, $ids, $policy);

                return $this->each($found, static fn(int $id) => $datastore->delete($id));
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
            return $this->restoreTrashed($datastore, $ids, $status, $policy->getTrashedStatuses(), $afterStatusWrite);
        }

        return $this->each($ids, function (int $id) use ($datastore, $status, $afterStatusWrite): void {
            // Read the status first, only when someone wants to hear about the change.
            $previous = $afterStatusWrite !== null ? $this->statusBefore($datastore, $id) : null;

            $datastore->update($id, ['status' => $status]);

            if ($afterStatusWrite !== null) {
                $afterStatusWrite($id, $status, $previous);
            }
        });
    }

    /**
     * Restores only records that are currently in the trash.
     *
     * @param array<int|string> $ids
     * @param string[] $trashedStatuses
     * @param callable(int,string,?string):void|null $afterStatusWrite runs after each successful status write
     */
    private function restoreTrashed(
        DatastoreHasPrimaryKey $datastore,
        array $ids,
        string $status,
        array $trashedStatuses,
        ?callable $afterStatusWrite = null
    ): int {
        $affected = 0;

        foreach ($ids as $id) {
            try {
                $record = $datastore->find((int) $id);

                if (!in_array($this->statusOf($record), $trashedStatuses, true)) {
                    continue;
                }

                $datastore->update((int) $id, ['status' => $status]);

                if ($afterStatusWrite !== null) {
                    $afterStatusWrite((int) $id, $status, $this->statusOf($record));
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
     * Checks every record against the policy before anything is deleted.
     *
     * @param array<int|string> $ids
     * @return int[] The ids that exist and may be deleted.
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
                $this->logger->logException($e);
                continue;
            }

            $found[] = (int) $id;
            $label = $this->labelFor($record, (int) $id);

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
                $blockers
            );
        }

        return $found;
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

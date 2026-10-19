<?php

namespace Siren\Core\Service\Services;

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
 * Actions with side-effects beyond a plain status write (event broadcasts,
 * obligation transitions, junction-table changes) are NOT handled here — those
 * belong in the resource's own domain service, which may still call this for the
 * plain-status portion of its action set.
 */
class StatusBulkActionService
{
    protected LoggerStrategy $logger;

    public function __construct(LoggerStrategy $logger)
    {
        $this->logger = $logger;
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
     * @param array<int|string>   $ids
     * @param array<string,string> $actionStatusMap action name => status value
     * @param string[]            $deleteActions   action names that hard-delete
     * @return int Number of records changed.
     */
    public function apply(
        DatastoreHasPrimaryKey $datastore,
        string $action,
        array $ids,
        array $actionStatusMap,
        array $deleteActions = ['permanent_delete']
    ): int {
        if (in_array($action, $deleteActions, true)) {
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

        return $this->each($ids, static fn(int $id) => $datastore->update($id, ['status' => $status]));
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

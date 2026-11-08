<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\Novatorius\Kernel\Database\WhereDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces\TaskRecordDatastore as TaskRecordDatastoreInterface;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces\TaskRecordDatastoreHandler;
use Siren\Vendor\Novatorius\Tasks\MySql\Models\TaskRecord;

class TaskRecordDatastore implements TaskRecordDatastoreInterface
{
    use WithDatastoreDecorator;
    use WhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    public function __construct(TaskRecordDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /** @inheritDoc */
    public function claimNextPending(string $lane): ?TaskRecord
    {
        return $this->datastoreHandler->claimNextPending($lane);
    }

    /** @inheritDoc */
    public function reapStaleClaims(int $timeoutSeconds): array
    {
        return $this->datastoreHandler->reapStaleClaims($timeoutSeconds);
    }

    /** @inheritDoc */
    public function workloadByResourceKey(string $lane, int $limit): array
    {
        return $this->datastoreHandler->workloadByResourceKey($lane, $limit);
    }

    /** @inheritDoc */
    public function completionAccuracyByResourceKey(int $sinceSeconds): array
    {
        return $this->datastoreHandler->completionAccuracyByResourceKey($sinceSeconds);
    }

    /** @inheritDoc */
    public function getQueueStats(): array
    {
        return $this->datastoreHandler->getQueueStats();
    }

    /** @inheritDoc */
    public function completedCountsSince(int $sinceSeconds): array
    {
        return $this->datastoreHandler->completedCountsSince($sinceSeconds);
    }
}

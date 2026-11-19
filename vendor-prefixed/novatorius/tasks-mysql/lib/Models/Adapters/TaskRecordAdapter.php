<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Vendor\Novatorius\Tasks\MySql\Models\TaskRecord;

class TaskRecordAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatterService
    ) {}

    /**
     * @param TaskRecord $model
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'type' => $model->getType(),
            'lane' => $model->getLane(),
            'payload' => $model->getPayload(),
            'status' => $model->getStatus(),
            'attempts' => $model->getAttempts(),
            'maxAttempts' => $model->getMaxAttempts(),
            'priority' => $model->getPriority(),
            'lastError' => $model->getLastError(),
            'availableAt' => $this->dateFormatterService->getDateStringOrNull($model->getAvailableAt()),
            'claimedAt' => $this->dateFormatterService->getDateStringOrNull($model->getClaimedAt()),
            'completedAt' => $this->dateFormatterService->getDateStringOrNull($model->getCompletedAt()),
            'estimatedSeconds' => $model->getEstimatedSeconds(),
            'resourceKey' => $model->getResourceKey(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    public function toModel(array $array): DataModel
    {
        return new TaskRecord(
            (int) Arr::get($array, 'id'),
            Arr::get($array, 'type'),
            Arr::get($array, 'lane', 'default'),
            Arr::get($array, 'payload'),
            Arr::get($array, 'status'),
            (int) Arr::get($array, 'attempts'),
            (int) Arr::get($array, 'maxAttempts'),
            (int) Arr::get($array, 'priority', 0),
            Arr::get($array, 'lastError'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'availableAt')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'claimedAt')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'completedAt')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            ($seconds = Arr::get($array, 'estimatedSeconds')) === null ? null : (float) $seconds,
            Arr::get($array, 'resourceKey'),
        );
    }
}

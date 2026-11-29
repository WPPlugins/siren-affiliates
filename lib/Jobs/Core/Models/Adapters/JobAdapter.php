<?php

namespace Siren\Jobs\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Jobs\Core\Models\Job;

class JobAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * Public projection for list/detail responses. The full payload is
     * kept out — executors own large inputs (full recipe JSON) that the
     * frontend never needs to render.
     *
     * @param Job $model
     * @return array<mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'orgId' => $model->getOrgId(),
            'jobId' => $model->getJobId(),
            'type' => $model->getType(),
            'subtype' => $model->getSubtype(),
            'status' => $model->getStatus(),
            'totalItems' => $model->getTotalItems(),
            'processedItems' => $model->getProcessedItems(),
            'failedItems' => $model->getFailedItems(),
            'progress' => $model->getProgress(),
            'result' => $model->getResult(),
            'errorMessage' => $model->getErrorMessage(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
            'dateModified' => $this->dateFormatterService->getDateStringOrNull($model->getModifiedDate()),
            'completedDate' => $this->dateFormatterService->getDateStringOrNull($model->getCompletedDate()),
            'attempts' => $model->getAttempts(),
            'nextAttemptDate' => $this->dateFormatterService->getDateStringOrNull($model->getNextAttemptDate()),
            'idempotencyKey' => $model->getIdempotencyKey(),
        ];
    }

    /** @param array<mixed> $array */
    public function toModel(array $array): DataModel
    {
        return new Job(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'orgId'),
            (string) Arr::get($array, 'jobId'),
            (string) Arr::get($array, 'type'),
            $this->nullableString(Arr::get($array, 'subtype')),
            (string) ($array['status'] ?? Job::STATUS_QUEUED),
            (int) Arr::get($array, 'totalItems'),
            (int) Arr::get($array, 'processedItems'),
            (int) Arr::get($array, 'failedItems'),
            $this->decodeJson(Arr::get($array, 'payload')),
            $this->decodeJson(Arr::get($array, 'progress')),
            $this->decodeJson(Arr::get($array, 'result')),
            $this->nullableString(Arr::get($array, 'errorMessage')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateModified')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'completedDate')),
            (int) Arr::get($array, 'attempts'),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'nextAttemptDate')),
            $this->nullableString(Arr::get($array, 'idempotencyKey')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'claimedUntil')),
            $this->nullableString(Arr::get($array, 'claimMark'))
        );
    }

    /** @return array<mixed> */
    protected function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    protected function nullableString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        return is_string($value) ? $value : (string) $value;
    }
}

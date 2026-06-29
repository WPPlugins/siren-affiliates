<?php

namespace Siren\Utilities\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Utilities\Core\Models\LogEntry;

class LogEntryAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param LogEntry $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'severity' => $model->getSeverity(),
            'message' => $model->getMessage(),
            'context' => json_encode($model->getContext(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        $rawContext = Arr::get($array, 'context', '{}');
        $decoded = is_string($rawContext) ? json_decode($rawContext, true) : $rawContext;
        $context = is_array($decoded) ? $decoded : [];

        return new LogEntry(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'orgId'),
            (int) Arr::get($array, 'severity'),
            (string) Arr::get($array, 'message', ''),
            $context,
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}

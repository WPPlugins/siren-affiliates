<?php

namespace Siren\Utilities\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Utilities\Core\Models\Moment;

/**
 * @implements ModelAdapter<Moment>
 */
class MomentAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param Moment $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'momentKey' => $model->getMomentKey(),
            'createdDate' => $this->dateFormatter->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return Moment
     */
    public function toModel(array $array): DataModel
    {
        return new Moment(
            (int) (Arr::get($array, 'id') ?? 0),
            (string) (Arr::get($array, 'momentKey') ?? ''),
            $this->dateFormatter->getDateTimeOrNull(Arr::get($array, 'createdDate'))
        );
    }
}

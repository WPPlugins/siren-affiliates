<?php

namespace Siren\Inbound\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Inbound\Core\Models\InboundPendingAlias;

/**
 * Converts pending order aliases to and from their table rows.
 *
 * @implements ModelAdapter<InboundPendingAlias>
 */
class InboundPendingAliasAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * @param InboundPendingAlias $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'sourceSlug' => $model->getSourceSlug(),
            'orderType' => $model->getOrderType(),
            'orderId' => $model->getOrderId(),
            'aliasId' => $model->getAliasId(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new InboundPendingAlias(
            (int) Arr::get($array, 'id'),
            (string) (Arr::get($array, 'sourceSlug') ?? ''),
            (string) (Arr::get($array, 'orderType') ?? ''),
            (string) (Arr::get($array, 'orderId') ?? ''),
            (string) (Arr::get($array, 'aliasId') ?? ''),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}

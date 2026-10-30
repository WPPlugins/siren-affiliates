<?php

namespace Siren\Obligations\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Obligations\Core\Models\ObligationSupersession;

/**
 * Converts obligation supersessions to and from their table rows.
 *
 * Typed for any model, as the migration channels that copy it read every
 * adapter that way. It accepts only a supersession.
 *
 * @implements ModelAdapter<DataModel>
 */
class ObligationSupersessionAdapter implements ModelAdapter
{
    public function __construct(protected DateFormatterService $dateFormatterService)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        if (!$model instanceof ObligationSupersession) {
            throw new \InvalidArgumentException(\esc_html('Expected an obligation supersession, got ' . get_class($model) . '.'));
        }

        return [
            'id' => $model->getId(),
            'supersededObligationId' => $model->getSupersededObligationId(),
            'supersedingObligationId' => $model->getSupersedingObligationId(),
            'transactionId' => $model->getTransactionId(),
            'reason' => $model->getReason(),
            'changeReference' => $model->getChangeReference(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        $superseding = Arr::get($array, 'supersedingObligationId');
        $transactionId = Arr::get($array, 'transactionId');
        $reference = Arr::get($array, 'changeReference');

        return new ObligationSupersession(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'supersededObligationId'),
            $superseding === null || $superseding === '' ? null : (int) $superseding,
            $transactionId === null || $transactionId === '' ? null : (int) $transactionId,
            (string) (Arr::get($array, 'reason') ?? ''),
            $reference === null || $reference === '' ? null : (string) $reference,
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated'))
        );
    }
}

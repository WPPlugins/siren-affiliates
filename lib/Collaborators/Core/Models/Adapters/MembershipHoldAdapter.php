<?php

namespace Siren\Collaborators\Core\Models\Adapters;

use DateTime;
use DateTimeInterface;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipHold;

/**
 * A membership hold to and from its stored row, every column of
 * MembershipHoldsTable except the tenant columns and dateCreated, which the
 * database writes. Dates are stored as the
 * database's date strings and read back as dates, and a missing date stays
 * null. `rowData` is stored as JSON
 * text and read back as an array, or null when empty. Stored text that is
 * not a JSON array or object throws, naming the hold. `openKey` is written
 * from the cause while the hold is open and is not on the model.
 *
 * @implements ModelAdapter<MembershipHold>
 */
class MembershipHoldAdapter implements ModelAdapter
{
    public function __construct(
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * @param MembershipHold $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        $rowData = $model->getRowData();

        return [
            'id' => $model->getId(),
            'collaboratorId' => $model->getCollaboratorId(),
            'placeType' => $model->getPlaceType(),
            'placeId' => $model->getPlaceId(),
            'source' => $model->getSource(),
            'sourceId' => $model->getSourceId(),
            'depth' => $model->getDepth(),
            'startedAt' => $this->dateString($model->getStartedAt()),
            'endsAt' => $this->dateString($model->getEndsAt()),
            'endedAt' => $this->dateString($model->getEndedAt()),
            'endSource' => $model->getEndSource(),
            'endSourceId' => $model->getEndSourceId(),
            'endDepth' => $model->getEndDepth(),
            'openKey' => $model->isOpen() ? $this->openKeyOf($model) : null,
            'finishedAt' => $this->dateString($model->getFinishedAt()),
            'attempts' => $model->getAttempts(),
            'nextAttemptAt' => $this->dateString($model->getNextAttemptAt()),
            'lastError' => $model->getLastError(),
            'deadAt' => $this->dateString($model->getDeadAt()),
            'rowData' => $rowData === null ? null : json_encode($rowData, JSON_THROW_ON_ERROR),
            'restoredFromId' => $model->getRestoredFromId(),
        ];
    }

    /**
     * @param array<string, mixed> $array
     * @return MembershipHold
     * @throws DatastoreErrorException When the stored rowData is not a JSON array or object.
     */
    public function toModel(array $array): DataModel
    {
        return new MembershipHold(
            (int) Arr::get($array, 'id'),
            (int) Arr::get($array, 'collaboratorId'),
            (string) Arr::get($array, 'placeType'),
            (int) Arr::get($array, 'placeId'),
            (string) Arr::get($array, 'source'),
            $this->intOrNull($array, 'sourceId'),
            $this->dateOrNull($array, 'startedAt'),
            $this->dateOrNull($array, 'endsAt'),
            $this->dateOrNull($array, 'endedAt'),
            $this->stringOrNull($array, 'endSource'),
            $this->intOrNull($array, 'endSourceId'),
            $this->intOrNull($array, 'depth'),
            $this->intOrNull($array, 'endDepth'),
            $this->dateOrNull($array, 'finishedAt'),
            (int) (Arr::get($array, 'attempts') ?? 0),
            $this->dateOrNull($array, 'nextAttemptAt'),
            $this->stringOrNull($array, 'lastError'),
            $this->dateOrNull($array, 'deadAt'),
            $this->rowDataOrNull($array),
            $this->intOrNull($array, 'restoredFromId'),
            // Read back only: toArray() leaves dateCreated to the database.
            $this->dateOrNull($array, 'dateCreated')
        );
    }

    /**
     * The open key the hold's cause holds while it is open, as
     * {@see MembershipCause::key()} builds it.
     */
    protected function openKeyOf(MembershipHold $hold): string
    {
        return $hold->getSource() . ':' . ($hold->getSourceId() ?? '');
    }

    protected function dateString(?DateTimeInterface $date): ?string
    {
        return $this->dateFormatter->getDateStringOrNull($date === null ? null : DateTime::createFromInterface($date));
    }

    /**
     * @param array<string, mixed> $array
     */
    protected function dateOrNull(array $array, string $column): ?DateTime
    {
        $value = Arr::get($array, $column);

        return $value === null || $value === '' ? null : $this->dateFormatter->getDateTimeOrNull((string) $value);
    }

    /**
     * @param array<string, mixed> $array
     */
    protected function intOrNull(array $array, string $column): ?int
    {
        $value = Arr::get($array, $column);

        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * @param array<string, mixed> $array
     */
    protected function stringOrNull(array $array, string $column): ?string
    {
        $value = Arr::get($array, $column);

        return $value === null || $value === '' ? null : (string) $value;
    }

    /**
     * The stored JSON as an array, or null when the column holds nothing.
     *
     * @param array<string, mixed> $array
     * @return array<string, mixed>|null
     * @throws DatastoreErrorException When the column holds text that is not a JSON array or object.
     */
    protected function rowDataOrNull(array $array): ?array
    {
        $value = Arr::get($array, 'rowData');

        if ($value === null || $value === '') {
            return null;
        }

        $decoded = json_decode((string) $value, true);

        if (!is_array($decoded)) {
            throw new DatastoreErrorException(\esc_html(sprintf('The stored row data of membership hold %d is not a JSON array or object.', (int) Arr::get($array, 'id'))));
        }

        return $decoded;
    }
}

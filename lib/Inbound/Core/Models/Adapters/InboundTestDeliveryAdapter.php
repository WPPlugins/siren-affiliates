<?php

namespace Siren\Inbound\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Inbound\Core\Models\InboundTestDelivery;

/**
 * @implements ModelAdapter<InboundTestDelivery>
 */
class InboundTestDeliveryAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

    /**
     * @param InboundTestDelivery $model
     * @return array<string, mixed>
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'sourceSlug' => $model->getSourceSlug(),
            'outcome' => $model->getOutcome(),
            'eventId' => $model->getEventId(),
            'eventType' => $model->getEventType(),
            'note' => $model->getNote(),
            'amount' => $model->getAmount(),
            'currency' => $model->getCurrency(),
            'externalId' => $model->getExternalId(),
            'customerId' => $model->getCustomerId(),
            'opportunityId' => $model->getOpportunityId(),
            'credits' => self::encodeCredits($model->getCredits()),
            'transactionId' => $model->getTransactionId(),
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($model->getCreatedDate()),
        ];
    }

    /**
     * @param array<mixed> $array
     */
    public function toModel(array $array): DataModel
    {
        return new InboundTestDelivery(
            (int) Arr::get($array, 'id'),
            (string) (Arr::get($array, 'sourceSlug') ?? ''),
            (string) (Arr::get($array, 'outcome') ?? ''),
            self::nullableString(Arr::get($array, 'eventId')),
            self::nullableString(Arr::get($array, 'eventType')),
            self::nullableString(Arr::get($array, 'note')),
            self::nullableInt(Arr::get($array, 'amount')),
            self::nullableString(Arr::get($array, 'currency')),
            self::nullableString(Arr::get($array, 'externalId')),
            self::nullableString(Arr::get($array, 'customerId')),
            self::nullableInt(Arr::get($array, 'opportunityId')),
            self::decodeCredits(Arr::get($array, 'credits')),
            $this->dateFormatterService->getDateTimeOrNull(Arr::get($array, 'dateCreated')),
            self::nullableInt(Arr::get($array, 'transactionId'))
        );
    }

    /**
     * Encodes the credits list for its LONGTEXT column.
     *
     * @param list<array{collaboratorId: int, collaboratorName: string, programId: int, programName: string}> $credits
     * @return string
     */
    public static function encodeCredits(array $credits): string
    {
        return json_encode($credits, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';
    }

    /**
     * @param mixed $raw
     * @return list<array{collaboratorId: int, collaboratorName: string, programId: int, programName: string}>
     */
    protected static function decodeCredits($raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        if (!is_array($decoded)) {
            return [];
        }

        $credits = [];

        foreach ($decoded as $credit) {
            if (!is_array($credit)) {
                continue;
            }

            $credits[] = [
                'collaboratorId' => (int) ($credit['collaboratorId'] ?? 0),
                'collaboratorName' => (string) ($credit['collaboratorName'] ?? ''),
                'programId' => (int) ($credit['programId'] ?? 0),
                'programName' => (string) ($credit['programName'] ?? ''),
            ];
        }

        return $credits;
    }

    /**
     * @param mixed $value
     */
    protected static function nullableString($value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    /**
     * @param mixed $value
     */
    protected static function nullableInt($value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}

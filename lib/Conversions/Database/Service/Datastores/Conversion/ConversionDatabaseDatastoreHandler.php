<?php

namespace Siren\Conversions\Database\Service\Datastores\Conversion;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Engagements\Database\Service\Datastores\Engagement\EngagementsTable;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationsTable;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastoreHandler;
use Siren\Conversions\Core\Models\Adapters\ConversionAdapter;
use Siren\Conversions\Core\Models\Conversion;

/**
 * Conversions, stored.
 *
 * On Siren Cloud a conversion and its obligation carry the Property of the
 * store whose sale they pay for, however they are written: from a store's
 * request, by Cloud's own engine work, or from the dashboard, such as a
 * manual attribution.
 *
 *  - A conversion takes its engagement's Property. A conversion whose
 *    engagement belongs to no store belongs to none.
 *  - An obligation takes the Property its conversions share, once a
 *    conversion points at it. One that pays for several stores' sales, or
 *    for sales of no store, belongs to none. An obligation no conversion
 *    points at keeps the Property it was written under.
 *
 * Elsewhere the tables have no Property column, and nothing is stamped.
 */
class ConversionDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ConversionDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ConversionsTable $table,
        ConversionAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        protected ?EngagementsTable $engagements = null,
        protected ?ObligationsTable $obligations = null,
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Conversion::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function create(array $attributes): DataModel
    {
        $conversion = parent::create($attributes);

        if (isset($attributes['obligationId'])) {
            $this->stampObligations([(int) $attributes['obligationId']]);
        }

        return $conversion;
    }

    /** @inheritDoc */
    public function updateCompound($ids, array $attributes): void
    {
        $tracksStore = $this->stampsProperties()
            && (array_key_exists('engagementId', $attributes) || array_key_exists('obligationId', $attributes));
        $before = $tracksStore && isset($ids['id'])
            ? $this->bookkeepingRows($this->table, ['obligationId'], 'id', [(int) $ids['id']])
            : [];

        if ($tracksStore && $this->namesEngagement($attributes)) {
            $attributes['propertyId'] = $this->engagementProperty((int) $attributes['engagementId']);
        }

        parent::updateCompound($ids, $attributes);

        if ($tracksStore) {
            $this->stampObligations(array_merge(
                array_column($before, 'obligationId'),
                [$attributes['obligationId'] ?? null]
            ));
        }
    }

    /** @inheritDoc */
    protected function deriveAttributes(array $attributes): array
    {
        if ($this->stampsProperties() && $this->namesEngagement($attributes)) {
            $attributes['propertyId'] = $this->engagementProperty((int) $attributes['engagementId']);
        }

        return $attributes;
    }

    /**
     * Whether the row names a real engagement. One a move landed ahead of its
     * engagement holds 0 for now, and keeps the Property it was written under.
     *
     * @param array<string, mixed> $attributes
     */
    protected function namesEngagement(array $attributes): bool
    {
        return (int) ($attributes['engagementId'] ?? 0) > 0;
    }

    /**
     * Whether this platform's tables carry a Property, and the handler can
     * reach the tables it stamps from.
     */
    protected function stampsProperties(): bool
    {
        return $this->engagements !== null
            && $this->obligations !== null
            && $this->tableHasColumn($this->table, 'propertyId');
    }

    /**
     * The Property of the store the engagement belongs to, or null for none.
     */
    protected function engagementProperty(int $engagementId): ?int
    {
        if ($this->engagements === null) {
            return null;
        }

        $propertyId = $this->bookkeepingRows($this->engagements, ['propertyId'], 'id', [$engagementId])[0]['propertyId'] ?? null;

        return $propertyId === null ? null : (int) $propertyId;
    }

    /**
     * Gives each obligation the Property its conversions share, or none.
     *
     * @param array<int, mixed> $obligationIds
     */
    protected function stampObligations(array $obligationIds): void
    {
        if (!$this->stampsProperties() || $this->obligations === null) {
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $obligationIds), static fn (int $id): bool => $id > 0)));

        foreach ($ids as $obligationId) {
            $properties = array_unique(array_map(
                static fn (mixed $value): string => $value === null ? '' : (string) $value,
                array_column($this->bookkeepingRows($this->table, ['propertyId'], 'obligationId', [$obligationId]), 'propertyId')
            ));

            if ($properties === []) {
                // No conversion points at it any more. It keeps its Property.
                continue;
            }

            $propertyId = count($properties) === 1 && reset($properties) !== '' ? (int) reset($properties) : null;
            $this->serviceProvider->queryStrategy->update($this->obligations, ['id' => $obligationId], ['propertyId' => $propertyId]);
        }
    }
}

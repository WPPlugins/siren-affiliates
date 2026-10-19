<?php

namespace Siren\Configs\Database\Service\Datastores\Config;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Configs\Core\Datastores\Config\Interfaces\SiteConfigDatastoreHandler;
use Siren\Configs\Core\Interfaces\ConfigValueProtector;
use Siren\Configs\Core\Models\Adapters\ConfigAdapter;
use Siren\Configs\Core\Models\Config;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Stores settings in the configs table.
 *
 * Every value passes through the platform's {@see ConfigValueProtector} on
 * its way in and out, so on Cloud the settings that hold credentials are
 * written encrypted and read back as plain text, and no caller has to know.
 *
 * The models the parent caches are the stored form. Values are opened only
 * on the way out of the public read methods, so the shared cache (Redis on
 * Cloud) never holds a credential in plain text.
 */
class ConfigDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements SiteConfigDatastoreHandler
{
    protected ConfigValueProtector $protector;

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ConfigsTable $table,
        ConfigAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        ConfigValueProtector $protector
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Config::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->protector = $protector;
    }

    /**
     * andWhere(), orWhere(), findBy() and findMultiple() all read through
     * here.
     *
     * @param array<mixed> $conditions
     * @return array<int, DataModel>
     */
    public function where(array $conditions, ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): array
    {
        $models = [];

        // The parent's docblock names an unbound template. Its rows are
        // Config models.
        /** @var DataModel $model */
        foreach (parent::where($conditions, $limit, $offset, $orderBy, $order) as $model) {
            $models[] = $this->reveal($model);
        }

        return $models;
    }

    /**
     * @inheritDoc
     *
     * @param array<mixed> $conditions
     * @param positive-int|null $limit
     * @return array<int, DataModel>
     */
    public function whereStored(array $conditions, ?int $limit = null): array
    {
        $models = [];

        /** @var DataModel $model */
        foreach (parent::where($conditions, $limit) as $model) {
            $models[] = $model;
        }

        return $models;
    }

    /** @inheritDoc */
    public function find($id): DataModel
    {
        return $this->reveal(parent::find($id));
    }

    /** @inheritDoc */
    public function create(array $attributes): DataModel
    {
        return $this->reveal(parent::create($this->protect($attributes)));
    }

    /** @inheritDoc */
    public function updateCompound($ids, array $attributes): void
    {
        parent::updateCompound($ids, $this->protect($attributes, $ids));
    }

    /** @inheritDoc */
    public function forgetCachedSetting(string $type, string $subtype, string $key): void
    {
        $this->forgetCachedCompound(['type' => $type, 'subtype' => $subtype, 'configKey' => $key]);
    }

    /**
     * Seals the value being written when its setting holds a credential.
     *
     * The setting's address comes from the attributes, falling back to the
     * key being updated, and to the stored row when neither names it.
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $ids
     * @return array<string, mixed>
     */
    protected function protect(array $attributes, array $ids = []): array
    {
        if (!array_key_exists('value', $attributes)) {
            return $attributes;
        }

        $address = array_merge($ids, $attributes);

        if ($ids !== [] && !isset($address['type'], $address['subtype'], $address['configKey'])) {
            // Settings are keyed by strings. The framework's docblock only
            // allows integer ids.
            /** @phpstan-ignore argument.type */
            $current = $this->findFromCompound($ids);

            if ($current instanceof Config) {
                $address += [
                    'type' => $current->getType(),
                    'subtype' => $current->getSubtype(),
                    'configKey' => $current->getKey(),
                ];
            }
        }

        $attributes['value'] = $this->protector->protect(
            (string) ($address['type'] ?? ''),
            (string) ($address['subtype'] ?? ''),
            (string) ($address['configKey'] ?? ''),
            $attributes['value']
        );

        return $attributes;
    }

    /**
     * Opens a stored value for the caller.
     */
    protected function reveal(DataModel $model): DataModel
    {
        if (!$model instanceof Config) {
            return $model;
        }

        $stored = $model->getValue();
        $value = $this->protector->reveal($model->getType(), $model->getSubtype(), $model->getKey(), $stored);

        if ($value === $stored) {
            return $model;
        }

        return new Config($model->getType(), $model->getSubtype(), $model->getKey(), $value);
    }
}

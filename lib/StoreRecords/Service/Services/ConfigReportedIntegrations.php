<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\StoreRecords\Core\Support\Rows;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Config;
use Siren\StoreRecords\Core\Interfaces\ReportedIntegrations;
use Siren\StoreRecords\Core\Models\ReportedIntegration;

/**
 * Keeps each Property's reported integrations in the org's config rows, one
 * row per integration under the Property, so no new table is needed. A
 * marker row says the site has reported at all, even an empty list.
 */
class ConfigReportedIntegrations implements ReportedIntegrations
{
    public const TYPE = 'reportedIntegrations';

    /** The row that says the site reported, whatever it reported. */
    protected const MARKER = '__reported';

    public function __construct(protected ConfigDatastore $configs)
    {
    }

    /** @inheritDoc */
    public function replace(int $propertyId, array $integrations): void
    {
        $subtype = (string) $propertyId;
        $keep = [self::MARKER => true];

        foreach ($integrations as $integration) {
            $keep[$integration->id] = true;
            $this->configs->setConfig(self::TYPE, $subtype, $integration->id, (string) json_encode([
                'name' => $integration->name,
                'supports' => $integration->supports,
            ]));
        }

        $this->configs->setConfig(self::TYPE, $subtype, self::MARKER, '1');

        foreach ($this->rows($propertyId) as $row) {
            if (!isset($keep[$row->getKey()])) {
                $this->configs->deleteConfig(self::TYPE, $subtype, $row->getKey());
            }
        }
    }

    /** @inheritDoc */
    public function forProperty(int $propertyId): ?array
    {
        $reported = false;
        $integrations = [];

        foreach ($this->rows($propertyId) as $row) {
            if ($row->getKey() === self::MARKER) {
                $reported = true;
                continue;
            }

            $data = json_decode((string) $row->getValue(), true);
            if (!is_array($data)) {
                continue;
            }

            $integrations[] = new ReportedIntegration(
                $row->getKey(),
                (string) ($data['name'] ?? $row->getKey()),
                self::strings($data['supports'] ?? [])
            );
        }

        usort($integrations, fn (ReportedIntegration $a, ReportedIntegration $b) => strcmp($a->id, $b->id));

        return $reported ? $integrations : null;
    }

    /**
     * @return list<Config>
     */
    protected function rows(int $propertyId): array
    {
        return Rows::of($this->configs->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => self::TYPE],
            ['column' => 'subtype', 'operator' => '=', 'value' => (string) $propertyId],
        ]), Config::class);
    }

    /**
     * @param mixed $values
     * @return list<string>
     */
    protected static function strings($values): array
    {
        return is_array($values) ? array_values(array_filter(array_map('strval', $values), fn (string $value) => $value !== '')) : [];
    }
}

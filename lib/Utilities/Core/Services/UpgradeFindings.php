<?php

namespace Siren\Utilities\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Config;

/**
 * What an upgrade found that an admin has to look at, kept until the admin
 * dismisses it or its cause is settled.
 *
 * Each finding belongs to one notice and has a key within it, such as a
 * program id, and a few values the notice needs. They live in the configs
 * table, so on Siren Cloud each org keeps its own.
 *
 * A flag marks that a check ran or still has work to do, for checks that
 * must run once per site or org, or again until they succeed.
 */
class UpgradeFindings
{
    public const TYPE = 'upgradeFinding';
    public const FLAG_TYPE = 'upgradeFlag';

    public function __construct(protected ConfigDatastore $configs)
    {
    }

    /**
     * Keeps one finding, replacing any with the same key.
     *
     * @param array<string, scalar|null|array<int|string, scalar|null>> $data
     * @throws DatastoreErrorException
     */
    public function record(string $notice, string $key, array $data = []): void
    {
        $this->configs->setConfig(self::TYPE, $notice, $key, (string) json_encode($data));
    }

    /**
     * Every finding of a notice, by key.
     *
     * @return array<string, array<string, mixed>>
     * @throws DatastoreErrorException
     */
    public function all(string $notice): array
    {
        try {
            /** @var Config[] $rows */
            $rows = $this->configs->andWhere([
                ['column' => 'type', 'operator' => '=', 'value' => self::TYPE],
                ['column' => 'subtype', 'operator' => '=', 'value' => $notice],
            ]);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $findings = [];

        foreach ($rows as $row) {
            $data = json_decode((string) $row->getValue(), true);
            $findings[$row->getKey()] = is_array($data) ? $data : [];
        }

        ksort($findings, SORT_NATURAL);

        return $findings;
    }

    /**
     * @throws DatastoreErrorException
     */
    public function forget(string $notice, string $key): void
    {
        $this->configs->deleteConfig(self::TYPE, $notice, $key);
    }

    /**
     * @throws DatastoreErrorException
     */
    public function forgetAll(string $notice): void
    {
        foreach (array_keys($this->all($notice)) as $key) {
            $this->forget($notice, (string) $key);
        }
    }

    /**
     * Replaces every finding of a notice with the given ones.
     *
     * @param array<string, array<string, scalar|null|array<int|string, scalar|null>>> $findings By key.
     * @throws DatastoreErrorException
     */
    public function replace(string $notice, array $findings): void
    {
        foreach (array_keys($this->all($notice)) as $key) {
            if (!array_key_exists($key, $findings)) {
                $this->forget($notice, (string) $key);
            }
        }

        foreach ($findings as $key => $data) {
            $this->record($notice, (string) $key, $data);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    public function setFlag(string $flag): void
    {
        $this->configs->setConfig(self::FLAG_TYPE, $flag, 'set', '1');
    }

    /**
     * @throws DatastoreErrorException
     */
    public function clearFlag(string $flag): void
    {
        $this->configs->deleteConfig(self::FLAG_TYPE, $flag, 'set');
    }

    public function hasFlag(string $flag): bool
    {
        try {
            return (string) $this->configs->getConfigValue(self::FLAG_TYPE, $flag, 'set', '') === '1';
        } catch (DatastoreErrorException $e) {
            return false;
        }
    }
}

<?php

namespace Siren\Programs\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Config;
use Siren\Programs\Core\Interfaces\SaleRule;
use Siren\Programs\Core\Interfaces\SaleRuleProvider;
use Siren\StoreRecords\Core\Support\Rows;

/**
 * Which sale rules a program or a distributor has on
 * (docs/architecture/enrollers-own-purchases.md, section 2).
 *
 * A rule a manager saved is one config row: type the owner's kind,
 * {@see PROGRAM} or {@see DISTRIBUTOR}, subtype the owner's id, key the
 * rule's id, value {@see ON} or {@see OFF}. A rule with no row, or with a
 * value Siren does not know, reads as the rule's default.
 *
 * Every rule of one owner is read in one query each time it is asked, an
 * owner with no rows included. Nothing is held between asks: Siren Cloud's
 * worker scores sales for every org in one long-lived process, and a rule a
 * manager saves in another process must reach its next sale. The config
 * datastore keeps the rows it fetched in the shared cache, so a saved row
 * costs one more statement only the first time. A failed read throws. Record
 * ids come from one counter for every org, so an owner needs no org beside it.
 *
 * Deleting a program removes its `program` rows
 * ({@see \Siren\Programs\Service\Listeners\RemoveDeletedProgramSettings}),
 * and moving a store to Siren Cloud carries them with every config row.
 */
class SaleRuleSettings
{
    public const PROGRAM = 'program';
    public const DISTRIBUTOR = 'distributor';
    public const ON = '1';
    public const OFF = '0';

    public function __construct(protected ConfigDatastore $configs, protected SaleRuleProvider $rules)
    {
    }

    /**
     * Whether the owner has this rule on. False for a rule nobody registered.
     *
     * @throws DatastoreErrorException
     */
    public function isOn(string $kind, int $ownerId, string $ruleId): bool
    {
        $rule = $this->rules->get($ruleId);

        return $rule !== null && $this->reads($rule, $this->savedFor($kind, $ownerId));
    }

    /**
     * The rules the owner has on, in the order they registered.
     *
     * @return list<SaleRule>
     * @throws DatastoreErrorException
     */
    public function rulesOn(string $kind, int $ownerId): array
    {
        $rules = $this->rules->getAll();

        if ($rules === []) {
            return [];
        }

        $saved = $this->savedFor($kind, $ownerId);

        return array_values(array_filter($rules, fn(SaleRule $rule): bool => $this->reads($rule, $saved)));
    }

    /**
     * The rules each owner of one kind has on, read for every owner in one
     * query. A program group reads its programs' rules this way, so a group
     * of any size costs one statement.
     *
     * @param list<int> $ownerIds
     * @return array<int, list<SaleRule>> The rules on, by owner id, an owner with none on included.
     * @throws DatastoreErrorException
     */
    public function rulesOnEach(string $kind, array $ownerIds): array
    {
        $ownerIds = array_values(array_unique($ownerIds));
        $rules = $this->rules->getAll();
        $saved = array_fill_keys($ownerIds, []);

        if ($ownerIds === []) {
            return [];
        }

        if ($rules !== []) {
            foreach (Rows::of($this->configs->andWhere([
                ['column' => 'type', 'operator' => '=', 'value' => $kind],
                ['column' => 'subtype', 'operator' => 'IN', 'value' => array_map('strval', $ownerIds)],
                ['column' => 'configKey', 'operator' => 'IN', 'value' => $this->rules->getKeys()],
            ]), Config::class) as $row) {
                $saved[(int) $row->getSubtype()][$row->getKey()] = (string) $row->getValue();
            }
        }

        $on = [];

        foreach ($saved as $ownerId => $values) {
            $on[$ownerId] = array_values(array_filter($rules, fn(SaleRule $rule): bool => $this->reads($rule, $values)));
        }

        return $on;
    }

    /**
     * Every registered rule's id, in the order they registered.
     *
     * @return list<string>
     */
    public function ruleIds(): array
    {
        return $this->rules->getKeys();
    }

    /**
     * Saves one rule for the owner. A rule nobody registered is not saved.
     *
     * @throws DatastoreErrorException
     */
    public function save(string $kind, int $ownerId, string $ruleId, bool $on): void
    {
        if ($this->rules->get($ruleId) === null) {
            return;
        }

        $this->configs->setConfig($kind, (string) $ownerId, $ruleId, $on ? self::ON : self::OFF);
    }

    /**
     * @param array<string, string> $saved
     */
    protected function reads(SaleRule $rule, array $saved): bool
    {
        return match ($saved[$rule->getId()] ?? null) {
            self::ON => true,
            self::OFF => false,
            default => $rule->isOnByDefault(),
        };
    }

    /**
     * @return array<string, string>
     * @throws DatastoreErrorException
     */
    protected function savedFor(string $kind, int $ownerId): array
    {
        $ids = $this->rules->getKeys();
        $saved = [];

        if ($ids !== []) {
            foreach (Rows::of($this->configs->andWhere([
                ['column' => 'type', 'operator' => '=', 'value' => $kind],
                ['column' => 'subtype', 'operator' => '=', 'value' => (string) $ownerId],
                ['column' => 'configKey', 'operator' => 'IN', 'value' => $ids],
            ]), Config::class) as $row) {
                $saved[$row->getKey()] = (string) $row->getValue();
            }
        }

        return $saved;
    }
}

<?php

namespace Siren\Programs\Database\Service\Datastores\MoneyFlips;

use DateTimeImmutable;
use DateTimeZone;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Core\Interfaces\SetIfEqualsStrategy;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Programs\Core\Models\MoneyCause;

/**
 * What the claims and sweeps datastores share: rows read and written inside
 * the current org's scope, and times kept in UTC.
 *
 * The classes using it read through the query strategy, write by primary key,
 * and take a row with {@see SetIfEqualsStrategy} when two workers may race
 * for it. Neither of those offers a conditional write on its own.
 *
 * Packet pkt/mo-flips.
 */
trait ReadsMoneyFlipRows
{
    protected DatabaseServiceProvider $database;

    protected TenantScopingStrategy $tenantScoping;

    protected SetIfEqualsStrategy $setIfEquals;

    /**
     * The key columns that scope a row to this org: the org id, or nothing
     * where there is one org. A row's own key follows it.
     *
     * @return array<string, int>
     */
    protected function key(Table $table, ?int $id = null): array
    {
        $key = array_map('intval', $this->tenantScoping->decorateCompoundKey([], $table));

        return $id === null ? $key : $key + ['id' => $id];
    }

    /**
     * Rows of the table in this org that match every condition, in order.
     *
     * @param list<array{0: string, 1: string, 2?: int|string}> $conditions Column, operator and value (none for IS NULL).
     * @param positive-int|null $limit
     * @param positive-int|null $offset
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function rows(Table $table, array $conditions, string $orderBy = 'id', ?int $limit = null, ?int $offset = null): array
    {
        /** @phpstan-ignore phpnomad.database.scope, phpnomad.database.scope (these datastores read through the query strategy, as the framework's handlers do) */
        $clause = (clone $this->database->clauseBuilder)->reset()->useTable($table);

        foreach ($this->key($table) as $column => $value) {
            /** @phpstan-ignore phpnomad.database.scope (see above) */
            $clause->andWhere($column, '=', $value);
        }

        foreach ($conditions as $condition) {
            /** @phpstan-ignore phpnomad.database.scope (see above) */
            $clause->andWhere($condition[0], $condition[1], ...(array_key_exists(2, $condition) ? [$condition[2]] : []));
        }

        /** @phpstan-ignore phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope (see above) */
        $query = (clone $this->database->queryBuilder)->reset()->from($table)->select('*')->where($clause)->orderBy($orderBy, 'ASC');

        if ($limit !== null) {
            /** @phpstan-ignore phpnomad.database.scope (see above) */
            $query->limit($limit);
        }

        if ($offset !== null) {
            /** @phpstan-ignore phpnomad.database.scope (see above) */
            $query->offset($offset);
        }

        try {
            /** @phpstan-ignore phpnomad.database.scope (see above) */
            $result = $this->database->queryStrategy->query($query);
        } catch (RecordNotFoundException) {
            return [];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = array_values($result);

        return $rows;
    }

    /**
     * The one row with this id in this org, or null.
     *
     * @return array<string, mixed>|null
     * @throws DatastoreErrorException
     */
    protected function rowWithId(Table $table, int $id): ?array
    {
        return $this->rows($table, [['id', '=', $id]], 'id', 1)[0] ?? null;
    }

    /**
     * Adds a row in this org and gives its id.
     *
     * @param array<string, int|string> $attributes
     * @throws DatastoreErrorException
     */
    protected function insertRow(Table $table, array $attributes): int
    {
        /** @phpstan-ignore phpnomad.database.scope (see above) */
        $ids = $this->database->queryStrategy->insert($table, $this->tenantScoping->decorateAttributes($attributes, $table));

        return (int) ($ids['id'] ?? 0);
    }

    /**
     * Sets columns on the row with this id in this org.
     *
     * @param array<string, int|string|null> $data
     * @throws DatastoreErrorException
     */
    protected function writeRow(Table $table, int $id, array $data): void
    {
        /** @phpstan-ignore phpnomad.database.scope (see above) */
        $this->database->queryStrategy->update($table, $this->key($table, $id), $data);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function deleteRow(Table $table, int $id): void
    {
        /** @phpstan-ignore phpnomad.database.scope (see above) */
        $this->database->queryStrategy->delete($table, $this->key($table, $id));
    }

    /**
     * Sets one column on the row with this id in this org, only while it still
     * holds $expected, and says whether this call matched.
     *
     * @throws DatastoreErrorException
     */
    protected function setWhileEquals(Table $table, int $id, string $column, string $expected, string $value): bool
    {
        return $this->setIfEquals->setIfEquals($table->getName(), $this->key($table, $id), $column, $expected, $value);
    }

    protected function causeOf(string $type, int $id): MoneyCause
    {
        return match ($type) {
            MoneyCause::DISTRIBUTOR => MoneyCause::distributor($id),
            MoneyCause::GROUP => MoneyCause::group($id),
            default => MoneyCause::program($id),
        };
    }

    protected function utc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    protected function fromUtc(mixed $time): ?DateTimeImmutable
    {
        if ($time === null || $time === '') {
            return null;
        }

        return new DateTimeImmutable((string) $time, new DateTimeZone('UTC'));
    }
}

<?php

namespace Siren\StoreRecords\Core\Support;

use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * What one identity write claims at its store: its match values, among the
 * live identities of the same Property and integration.
 *
 * Among live identities at one store, each match value belongs to one
 * identity, whichever match column holds it. For coupons that means a code or
 * a binding code names one store coupon. A deleted identity keeps its values
 * and claims nothing, which is why a unique index can't hold the rule and
 * {@see \Siren\StoreRecords\Service\Services\LiveIdentityMatchGuard} does.
 *
 * Values compare without regard to case, as the tables' collation compares
 * them.
 */
final class LiveIdentityMatch
{
    /** @var list<string> */
    private array $values;

    /**
     * @param string $kind The kind of record, such as `coupon`. It keeps one kind's locks apart from another's.
     * @param list<string> $matchColumns Every column a value may sit in, such as `code` and `bindingCode`.
     * @param array<array-key, string|null> $values The values this identity holds. Empty ones claim nothing.
     * @param bool $live False when the identity is deleted, which claims nothing.
     * @param int|null $identityId The identity being changed, which never conflicts with itself.
     * @param list<array{column: string, operator: string, value: mixed}> $storeConditions More conditions on which live identities at the store compete for the values. A customer's guest key holds among identities with no store id only, so it passes `platformId IS NULL`.
     */
    public function __construct(
        private string $kind,
        private int $propertyId,
        private string $integration,
        private array $matchColumns,
        array $values,
        private bool $live = true,
        private ?int $identityId = null,
        private array $storeConditions = []
    ) {
        $unique = [];

        foreach ($values as $value) {
            $value = trim((string) $value);

            if ($value !== '') {
                $unique[mb_strtolower($value)] = $value;
            }
        }

        ksort($unique, SORT_STRING);
        $this->values = array_values($unique);
    }

    /**
     * Whether the write claims anything that has to be checked.
     */
    public function claimsValues(): bool
    {
        return $this->live && $this->values !== [];
    }

    /**
     * @return list<string>
     */
    public function getValues(): array
    {
        return $this->values;
    }

    /**
     * One lock per claimed value at this store, in a fixed order, so two
     * writers that claim the same values take their locks in the same order.
     *
     * @return list<string>
     */
    public function lockKeys(): array
    {
        $keys = [];

        foreach ($this->values as $value) {
            $keys[] = "{$this->kind}-identity:" . hash('sha256', $this->propertyId . "\0" . $this->integration . "\0" . mb_strtolower($value));
        }

        sort($keys, SORT_STRING);

        return $keys;
    }

    /**
     * The conditions that find another live identity at this store holding
     * any of the claimed values, in any match column.
     *
     * @return list<array{type: string, clauses: list<array{column: string, operator: string, value: mixed}>}>
     */
    public function conflictConditions(): array
    {
        $store = [
            ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $this->propertyId],
            ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $this->integration],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ];

        if ($this->identityId !== null) {
            $store[] = ['column' => Fields::ID, 'operator' => '!=', 'value' => $this->identityId];
        }

        foreach ($this->storeConditions as $condition) {
            $store[] = $condition;
        }

        $holders = [];
        foreach ($this->matchColumns as $column) {
            $holders[] = ['column' => $column, 'operator' => 'IN', 'value' => $this->values];
        }

        return [
            ['type' => 'AND', 'clauses' => $store],
            ['type' => 'OR', 'clauses' => $holders],
        ];
    }

    public function describe(): string
    {
        $store = $this->integration === Fields::EVERY_INTEGRATION ? 'every integration' : "integration {$this->integration}";

        return sprintf(
            'Another live %s identity on Property %d and %s already holds %s.',
            $this->kind,
            $this->propertyId,
            $store,
            implode(' or ', array_map(fn (string $value) => '"' . $value . '"', $this->values))
        );
    }
}

<?php

namespace Siren\StoreRecords\Core\Support;

/**
 * Keeps the rows of one model class from a datastore read, in order.
 *
 * The datastore interfaces return rows of an open template type, so callers
 * that work on any kind narrow them here, by the model interface they need.
 */
final class Rows
{
    /**
     * @template T of object
     * @param array<mixed> $rows
     * @param class-string<T> $class
     * @return list<T>
     */
    public static function of(array $rows, string $class): array
    {
        $kept = [];

        foreach ($rows as $row) {
            if ($row instanceof $class) {
                $kept[] = $row;
            }
        }

        return $kept;
    }
}

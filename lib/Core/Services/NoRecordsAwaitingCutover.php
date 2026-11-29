<?php

namespace Siren\Core\Services;

use Siren\Core\Interfaces\RecordsAwaitingCutover;

/**
 * A platform that imports no store's records: none of its records waits for
 * a store's cutover. WordPress binds it, and so does every build until
 * Siren Cloud's migration initializer binds the reading one.
 */
final class NoRecordsAwaitingCutover implements RecordsAwaitingCutover
{
    public function awaitingCutover(string $entity, array $ids): array
    {
        return [];
    }

    public function notAwaitingCondition(string $entity, string $alias): ?string
    {
        return null;
    }
}

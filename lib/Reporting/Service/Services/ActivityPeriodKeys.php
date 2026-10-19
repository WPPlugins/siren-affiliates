<?php

namespace Siren\Reporting\Service\Services;

/**
 * What picks the activity row an engagement counts toward, beyond the
 * collaborator, the activity type and the period.
 *
 * A platform that keeps nothing more in the key, as WordPress, adds no
 * condition. Siren Cloud keeps a row for each store a collaborator works
 * with and binds a version that adds the store
 * ({@see \Siren\SaaS\Properties\StoreActivityPeriodKeys}).
 */
class ActivityPeriodKeys
{
    /**
     * The Property of a reporting row that counts no store's activity, where
     * the platform keeps rows per store. A real value rather than NULL, so
     * the unique key holds for those rows too.
     */
    public const NO_STORE = 0;

    /**
     * @return array<int, array{column: string, operator: string, value: mixed}>
     */
    public function keyConditions(): array
    {
        return [];
    }
}

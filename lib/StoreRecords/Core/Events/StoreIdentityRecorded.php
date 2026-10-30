<?php

namespace Siren\StoreRecords\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Models\IdentityOutcome;

/**
 * Siren recorded what a store reported about its copy of a record: a new
 * identity, a change to one, or an identity adopting the store's id.
 *
 * It is raised once the write is saved, for every kind, so listeners that
 * work for every kind, such as the merge suggestions, hear about every
 * identity. A kind's own listeners check {@see getKind()}.
 */
final class StoreIdentityRecorded implements Event
{
    public function __construct(protected readonly IdentityOutcome $outcome)
    {
    }

    public function getKind(): string
    {
        return $this->outcome->kind;
    }

    public function getOutcome(): IdentityOutcome
    {
        return $this->outcome;
    }

    public static function getId(): string
    {
        return 'store_identity_recorded';
    }
}

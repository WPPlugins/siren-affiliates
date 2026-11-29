<?php

namespace Siren\Collaborators\Core\Interfaces;

/**
 * The membership write observers this build runs, in the order the ledger
 * calls them. A build that registers none answers an empty list, and the
 * ledger then adds no statement and no call to any write.
 *
 * S7-F9 binds it in the Collaborators service initializer, and a module
 * adds its observer through the registry event that packet adds, as a kind
 * of place is added through MembershipKindRegistryInitiated.
 */
interface MembershipWriteObservers
{
    /**
     * @return list<MembershipWriteObserver>
     */
    public function all(): array;
}

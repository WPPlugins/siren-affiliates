<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Interfaces\MembershipWriteObserver;

/**
 * Broadcast once, the first time the membership ledger asks for its write
 * observers. A module that keeps something derived from memberships adds its
 * observer here, as a domain adds its kind of place through
 * {@see MembershipKindRegistryInitiated}. A build where no module adds one
 * runs the ledger with none.
 */
final class MembershipWriteObserverRegistryInitiated implements Event
{
    /**
     * @param \ArrayObject<int, MembershipWriteObserver> $observers The registry's list, which add() fills.
     */
    public function __construct(private readonly \ArrayObject $observers)
    {
    }

    public function add(MembershipWriteObserver $observer): void
    {
        $this->observers->append($observer);
    }

    public static function getId(): string
    {
        return 'membership_write_observer_registry_initiated';
    }
}

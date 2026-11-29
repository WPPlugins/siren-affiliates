<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\MembershipWriteObserverRegistryInitiated;
use Siren\Collaborators\Core\Interfaces\MembershipWriteObserver;
use Siren\Collaborators\Core\Interfaces\MembershipWriteObservers;

/**
 * The membership write observers this build runs. The first all()
 * broadcasts {@see MembershipWriteObserverRegistryInitiated} and keeps what
 * its listeners added, in that order. A build where none adds one answers
 * an empty list.
 */
class MembershipWriteObserverRegistry implements MembershipWriteObservers
{
    /** @var list<MembershipWriteObserver>|null */
    protected ?array $observers = null;

    public function __construct(protected EventStrategy $events)
    {
    }

    /** @inheritDoc */
    public function all(): array
    {
        if ($this->observers === null) {
            /** @var \ArrayObject<int, MembershipWriteObserver> $added */
            $added = new \ArrayObject();
            $this->events->broadcast(new MembershipWriteObserverRegistryInitiated($added));
            $this->observers = array_values($added->getArrayCopy());
        }

        return $this->observers;
    }
}

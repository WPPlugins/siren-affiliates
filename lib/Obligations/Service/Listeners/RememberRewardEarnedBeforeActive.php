<?php

namespace Siren\Obligations\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Services\MovingIn;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\RewardsEarnedBeforeActive;

/**
 * Remembers a reward made for a person on their way in
 * ({@see RewardsEarnedBeforeActive}).
 *
 * It listens to the obligations datastore's own `RecordCreated`, which every
 * way a reward is made raises: a sale, a renewal, a team layer, a pool
 * share, a metric credit and a reward a manager enters by hand. A reward
 * moving in from a store is not marked ({@see MovingIn}). A failure is
 * logged and never fails the write that raised it.
 *
 * @implements CanHandle<Event>
 */
class RememberRewardEarnedBeforeActive implements CanHandle
{
    public function __construct(
        protected RewardsEarnedBeforeActive $rewards,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecordCreated) {
            return;
        }

        $record = $event->getRecord();

        // A reward moving in from a store was earned there, and the store's
        // status of its collaborator then is not known here.
        if (!$record instanceof Obligation || MovingIn::isRunning()) {
            return;
        }

        try {
            $this->rewards->rememberIfEarnedBeforeActive($record);
        } catch (\Throwable $e) {
            $this->logger->error("Could not record whether reward {$record->getId()} was earned before its collaborator was active: {$e->getMessage()}", ['exception' => $e]);
        }
    }
}

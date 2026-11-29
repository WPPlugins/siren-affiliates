<?php

namespace Siren\Programs\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Collaborators\Core\Enums\MembershipSource;
use Siren\Collaborators\Core\Interfaces\MembershipKindStorageService;
use Siren\Collaborators\Core\Interfaces\MembershipWriteObserver;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Programs\Core\Models\MoneyCause;
use Siren\Programs\Core\Tasks\ReleaseRemovedMoneyFlips;

/**
 * The money flip, on the membership ledger (AE-A54, packet S15-J1). Every
 * path that adds or removes a program, distributor or collaborator group
 * membership goes through the ledger, and the ledger calls this once per
 * call, so no path calls {@see MoneyFlips} around a membership write of its
 * own. Status flips ({@see \Siren\Collaborators\Core\Services\CollaboratorStatusFlips})
 * and the flips of a record's own verdict ({@see MoneyFlips::beforeSource()})
 * are not membership writes and stay with their writers.
 *
 * The ledger does not say whether a call adds or removes, so before() reads
 * who already holds a row at the place, one read whatever the count, and
 * after() splits the changed collaborators by it:
 *
 * - **Added** (no row before, a row now). Adding can only turn an answer
 *   from no to yes, so they go to {@see MoneyFlips::afterAdded()} with the
 *   place, which opens one sweep for all of them. The request reads only
 *   whether the place could pay anyone and writes one row, however many are
 *   added. The flip itself is raised by the sweep task.
 * - **Removed** (a row before). Removing can only turn an answer from yes to
 *   no, and only from a place that pays money. So when the place could pay
 *   anyone, one read, the request queues one {@see ReleaseRemovedMoneyFlips}
 *   task naming them, which hands each to {@see MoneyFlips::after()} as paid
 *   before, off the request. Who then answers no has her claim released,
 *   which does nothing when she has none, and who still answers yes keeps
 *   it. A removal from a place that pays nothing queues nothing. So the
 *   request reads no one's answer, however many it removes. A task that
 *   cannot be queued is logged at error, "The money flip claims of people a
 *   removal took out could not be queued for release.", with `count` and
 *   `exception`, and the write stands.
 *
 * A row the ledger puts back after a time limit deleted it, because someone
 * added the person at that moment, was there before the call, so it counts
 * as a removal that left her where she was, and raises nothing.
 *
 * A write whose cause is a migration is ignored, adds and removals alike: no
 * claim, no raise, no release. A collaborator a move brings in did not start
 * earning money on the day of the move, and the event would tell every
 * listener she did. A moved person who is paid reads yes before any later
 * add, so a later add raises nothing, and one who is not reads no until a
 * real change makes it yes. The ledger's before() carries no cause, so the
 * one read of who holds a row still happens for a migration's call.
 *
 * When the read of who holds a row fails, before() answers null and after()
 * reads it again after the write, where a row means added. A failure in
 * after() reaches the ledger, which logs it at error and keeps the write.
 */
class MoneyFlipMembershipObserver implements MembershipWriteObserver
{
    public function __construct(
        protected MoneyFlips $flips,
        protected MembershipKindStorageService $kinds,
        protected CollaboratorMoneyService $money,
        protected DelayedTaskStrategy $delayed,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Who of these already holds a row at the place.
     *
     * @param list<int> $collaboratorIds
     * @return list<int>|null The members among them, or null when they could not be read.
     */
    public function before(array $collaboratorIds, MembershipPlace $place): mixed
    {
        try {
            return $this->membersAt($place, $collaboratorIds);
        } catch (DatastoreErrorException) {
            return null;
        }
    }

    /**
     * @param list<int>|null $token What before() answered.
     * @param list<int> $changedIds
     * @throws DatastoreErrorException When a read, the claims or the sweep cannot be reached.
     */
    public function after(mixed $token, array $changedIds, MembershipPlace $place, MembershipCause $cause): void
    {
        if ($cause->source === MembershipSource::Migration || $changedIds === []) {
            return;
        }

        if (is_array($token)) {
            $removed = array_values(array_intersect($changedIds, $token));
            $added = array_values(array_diff($changedIds, $token));
        } else {
            $added = $this->membersAt($place, $changedIds);
            $removed = array_values(array_diff($changedIds, $added));
        }

        if ($added !== []) {
            $this->flips->afterAdded($added, [self::causeOf($place)]);
        }

        if ($removed !== [] && $this->money->causePaysMoney(self::causeOf($place))) {
            try {
                $this->delayed->dispatchAfter(new ReleaseRemovedMoneyFlips($removed), 1);
            } catch (TaskDispatchFailedException $e) {
                $this->logger->error('The money flip claims of people a removal took out could not be queued for release.', [
                    'count' => count($removed),
                    'exception' => $e::class,
                ]);
            }
        }
    }

    /**
     * @param list<int> $collaboratorIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function membersAt(MembershipPlace $place, array $collaboratorIds): array
    {
        $kind = $this->kinds->get($place->type);

        if ($kind === null || $collaboratorIds === []) {
            return [];
        }

        try {
            return array_map('intval', array_keys($kind->rowsOf($place->id, $collaboratorIds)));
        } catch (RecordNotFoundException) {
            return [];
        }
    }

    protected static function causeOf(MembershipPlace $place): MoneyCause
    {
        return match ($place->type) {
            MembershipPlace::DISTRIBUTOR => MoneyCause::distributor($place->id),
            MembershipPlace::COLLABORATOR_GROUP => MoneyCause::group($place->id),
            default => MoneyCause::program($place->id),
        };
    }
}

<?php

namespace Siren\Fulfillments\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Enums\PayoutWaitingReasons;
use Siren\Fulfillments\Core\Events\PayoutStartedWaiting;
use Siren\Fulfillments\Core\Events\PayoutStillWaitingOnCollaborator;
use Siren\Fulfillments\Core\Events\PayoutWaitingOnCollaborator;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Core\Models\PayoutActor;
use Siren\Utilities\Core\Interfaces\MomentLedger;
use Siren\Core\Services\RecordsTheSiteOwns;

/**
 * Records payouts that wait on their collaborator, and tells the
 * collaborator once when a wait begins and once more a week later.
 *
 * A wait belongs to the collaborator, not to one payout. It begins when a
 * payout starts waiting and nothing else of theirs waits, and every payout
 * that starts waiting before it ends joins it and takes its date. It ends
 * once nothing of theirs waits: the payouts were sent, paid by hand, or put
 * back to unpaid. So a collaborator with three payouts waiting hears once,
 * and hears again only after a later wait begins.
 *
 * The notice and the reminder each record a moment keyed by the collaborator
 * and the day the wait began, so neither goes out twice for one wait, even
 * when the sweep that sends reminders runs again or two payouts start
 * waiting at once.
 *
 * It also raises {@see PayoutStartedWaiting} for the payout itself when it
 * starts waiting or its reason changes, so the payout's activity says what it
 * waits for.
 *
 * @see \Siren\Fulfillments\Service\Services\AutofulfillmentService Marks a payout waiting.
 */
class PayoutWaitingRecorder
{
    /** How long a wait lasts before the collaborator is reminded. */
    public const REMIND_AFTER_DAYS = 7;

    /** The most waiting payouts one reminder sweep reads. */
    public const SWEEP_LIMIT = 500;

    public function __construct(
        protected PayoutDatastore $payouts,
        protected DateFormatterService $dateFormatter,
        protected MomentLedger $moments,
        protected EventStrategy $events,
        protected CollaboratorAvailabilityService $collaboratorAvailability,
        protected ?LoggerStrategy $logger = null,
        protected ?RecordsTheSiteOwns $siteOwns = null
    ) {
    }

    /**
     * Marks the payout as waiting on its collaborator for the given reason,
     * and announces the wait when it is the first thing of theirs to wait.
     *
     * The payout goes back to `unpaid`, since nothing was sent, and loses any
     * failure an earlier attempt left on it.
     *
     * @param string $reason One of {@see PayoutWaitingReasons}.
     * @param PayoutActor|null $actor The member who started a manual attempt. Null for an automatic run.
     * @return Payout The payout as it stands after the change.
     * @throws DatastoreErrorException
     */
    public function markWaiting(Payout $payout, string $reason, ?PayoutActor $actor = null): Payout
    {
        $alreadyWaiting = $payout->getWaitingReason() !== null && $payout->getWaitingDate() !== null;
        $since = $alreadyWaiting ? $payout->getWaitingDate() : $this->waitStartedFor($payout);
        $begins = $since === null;
        // The payout's own record says whether this is news for it. A later
        // attempt that finds the same reason changes nothing here.
        $reasonChanged = !$alreadyWaiting || $payout->getWaitingReason() !== $reason;
        $since ??= new DateTime();

        $this->payouts->update($payout->getId(), [
            'status' => 'unpaid',
            'waitingReason' => $reason,
            'dateWaiting' => $this->dateFormatter->getDateStringOrNull($since),
            'failureReason' => null,
            'dateFailed' => null,
        ]);

        try {
            /** @var Payout $waiting */
            $waiting = $this->payouts->find($payout->getId());
        } catch (RecordNotFoundException) {
            return $payout;
        }

        if ($begins && $this->moments->first(self::noticeKey($waiting))) {
            $this->events->broadcast(new PayoutWaitingOnCollaborator($waiting));
        }

        // The payout is already saved as waiting. A listener that fails must
        // not change what the attempt returns, so it is logged and dropped.
        // The moment ledger keeps two attempts that race from both announcing
        // the same reason for the same payout.
        if ($reasonChanged) {
            try {
                if ($this->moments->first(self::startedKey($waiting, $reason))) {
                    $this->events->broadcast(new PayoutStartedWaiting($waiting, $actor));
                }
            } catch (\Throwable $e) {
                $this->logger?->error("Payout {$waiting->getId()} is waiting, and recording why failed: " . $e->getMessage(), ['exception' => $e]);
            }
        }

        return $waiting;
    }

    /**
     * Reminds each collaborator whose wait began a week or more before `$now`
     * and still has a payout waiting. Each wait is reminded once.
     *
     * @return int How many collaborators were reminded.
     * @throws DatastoreErrorException
     */
    public function remind(DateTime $now): int
    {
        $cutoff = (clone $now)->modify('-' . self::REMIND_AFTER_DAYS . ' days');

        /** @var Payout[] $due */
        $due = $this->payouts->andWhere([
            ['column' => 'status', 'operator' => '=', 'value' => 'unpaid'],
            ['column' => 'waitingReason', 'operator' => 'IS NOT NULL', 'value' => null],
            ['column' => 'dateWaiting', 'operator' => '<=', 'value' => $this->dateFormatter->getDateStringOrNull($cutoff)],
        ], self::SWEEP_LIMIT, null, 'id', 'ASC');

        // A payout a store's move copied stays the site's until that store
        // cuts over. The site reminds its collaborator meanwhile.
        $due = $this->siteOwns?->leaveOut('payout', $due) ?? $due;

        $oldest = [];

        foreach ($due as $payout) {
            if ($payout->isWaitingOnCollaborator() && !isset($oldest[$payout->getCollaboratorId()])) {
                $oldest[$payout->getCollaboratorId()] = $payout;
            }
        }

        $reminded = 0;

        foreach ($oldest as $collaboratorId => $payout) {
            // A collaborator who may not be paid now is not chased for setup:
            // one in the trash, and one on their way in who isn't active yet.
            // Restoring or activating them leaves the reminder to the next
            // sweep.
            if (!$this->collaboratorAvailability->mayBePaidNow($collaboratorId)) {
                continue;
            }

            if ($this->moments->first(self::reminderKey($payout))) {
                $this->events->broadcast(new PayoutStillWaitingOnCollaborator($payout));
                $reminded++;
            }
        }

        return $reminded;
    }

    /**
     * The collaborator's payouts that wait on them, oldest first. Pass a
     * payout method's id to read only the payouts that wait on that method.
     *
     * @return list<Payout>
     * @throws DatastoreErrorException
     */
    public function waitingFor(int $collaboratorId, ?string $methodId = null): array
    {
        $conditions = [
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'status', 'operator' => '=', 'value' => 'unpaid'],
            ['column' => 'waitingReason', 'operator' => 'IS NOT NULL', 'value' => null],
        ];

        if ($methodId !== null) {
            $reasons = PayoutWaitingReasons::forMethod($methodId);

            if ($reasons === []) {
                return [];
            }

            $conditions[] = ['column' => 'waitingReason', 'operator' => 'IN', 'value' => $reasons];
        }

        /** @var Payout[] $payouts */
        $payouts = $this->payouts->andWhere($conditions, null, null, 'id', 'ASC');

        return array_values(array_filter($payouts, static fn(Payout $payout): bool => $payout->isWaitingOnCollaborator()));
    }

    /**
     * The moment's key for a payout's own waiting note: the payout, then the
     * reason. A reason that clears and later returns is not noted again.
     */
    public static function startedKey(Payout $payout, string $reason): string
    {
        return 'payout-waiting-note:' . $payout->getId() . ':' . $reason;
    }

    /**
     * The moment's key for the notice that a wait began.
     */
    public static function noticeKey(Payout $payout): string
    {
        return 'payout-waiting:' . $payout->getCollaboratorId() . ':' . ($payout->getWaitingDate()?->getTimestamp() ?? 0);
    }

    /**
     * The moment's key for the reminder about a wait.
     */
    public static function reminderKey(Payout $payout): string
    {
        return 'payout-waiting-reminder:' . $payout->getCollaboratorId() . ':' . ($payout->getWaitingDate()?->getTimestamp() ?? 0);
    }

    /**
     * When the collaborator's current wait began, read from their other
     * waiting payouts, or null when nothing else of theirs waits.
     *
     * @throws DatastoreErrorException
     */
    protected function waitStartedFor(Payout $payout): ?DateTime
    {
        $since = null;

        foreach ($this->waitingFor($payout->getCollaboratorId()) as $other) {
            if ($other->getId() === $payout->getId()) {
                continue;
            }

            $date = $other->getWaitingDate();

            if ($date !== null && ($since === null || $date < $since)) {
                $since = $date;
            }
        }

        return $since;
    }
}

<?php

namespace Siren\Properties\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorAccountCheck;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Properties\Core\Datastores\StoreCollaborator\Interfaces\StoreCollaboratorDatastore;
use Siren\Properties\Core\Interfaces\CollaboratorMergeConfirmationSender;
use Siren\Properties\Core\Interfaces\MovedCollaboratorEmailSender;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Models\StoreCollaborator;
use Siren\Properties\Core\Services\ConnectedSiteStateService;

/**
 * Tells the collaborators a store's move brought to Siren Cloud that the
 * store's program moved, and when.
 *
 * A moved collaborator is one the store's migration created, with its own
 * association to the store ({@see StoreCollaborator::SOURCE_MIGRATION}) and
 * no merge waiting. One waits for the email while they are active, have not
 * set up a login, and their store has switched over. A pending or inactive
 * one is left to the store, as an applicant would be, and one with a login
 * has nothing to set up.
 *
 * The email says the program runs on Siren Cloud and that referrals and
 * earnings came with the person. Neither is true until the store switches
 * over, and a copy can fail or be abandoned before then, so nothing goes out
 * earlier:
 *
 *  - As the first copy creates a record, the record is marked as owed word of
 *    the move ({@see owe()}). The mark is the only thing that makes Siren
 *    email anyone on its own. Records from before Siren kept it carry none, so
 *    a store that switched over earlier hears nothing more, whether or not
 *    its people were emailed. A record that lands after the switch carries
 *    none either, so a later run mails nobody
 *    ({@see \Siren\Migration\Service\Services\MigrationImportService}).
 *  - Once the store has reported that it switched over, a sweep sends what is
 *    owed ({@see sendDue()}). The organization's {@see MoveEmailSetting}
 *    decides, as it stands then. Off, nothing goes out and nothing stays owed.
 *    Unreadable, nothing goes out, nothing is settled, and the next sweep
 *    decides. A record that waits to merge gets the request to confirm
 *    instead.
 *  - A send that failed or was held back stays owed and is tried again after
 *    {@see RETRY_SECONDS}, for {@see GIVE_UP_SECONDS}. After that, the
 *    merchant can still send it.
 *  - From the Collaborators screen, a merchant sends it whenever they ask,
 *    once the store has switched over, to whichever waiting collaborators
 *    they pick. One emailed before gets it again only when the merchant
 *    asked to send it again, so a screen that hasn't heard about a send
 *    can't repeat it.
 *
 * Each record's first email is one named delivery, whichever path sends it,
 * so a crash between sending and recording, or two paths at once, reaches the
 * person once. Only a merchant's request after that makes a new delivery.
 *
 * The record keeps when it was last emailed.
 */
class MovedCollaboratorEmails
{
    /** Why a collaborator got no email: the move didn't bring them. */
    public const NOT_MOVED = 'This collaborator did not come with a store\'s move.';

    /** Why a collaborator got no email: they are not active. */
    public const NOT_ACTIVE = 'Only active collaborators get the move email.';

    /** Why a collaborator got no email: they have a login already. */
    public const HAS_ACCOUNT = 'This collaborator has already set up their login.';

    /** Why a collaborator got no email: it went to them already, and nobody asked to send it again. */
    public const ALREADY_EMAILED = 'This collaborator already got the move email.';

    /** Why a collaborator got no email: their store has not switched over. */
    public const NOT_SWITCHED_OVER = 'This collaborator\'s store has not switched over to Siren Cloud yet.';

    /** Ids per IN list. */
    protected const CHUNK = 500;

    /** How long a send that failed or was held back waits for its next try. */
    public const RETRY_SECONDS = 3600;

    /** How long after the switch, or the record's landing if later, Siren keeps trying. */
    public const GIVE_UP_SECONDS = 604800;

    public function __construct(
        protected StoreCollaboratorDatastore $storeCollaborators,
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorAccountCheck $accounts,
        protected MovedCollaboratorEmailSender $sender,
        protected MoveEmailSetting $setting,
        protected PropertyContextProvider $properties,
        protected ConnectedSiteStateService $states,
        protected CollaboratorMergeConfirmationSender $merges,
        protected TenantContextProvider $tenant,
        protected LoggerStrategy $logger,
    ) {
    }

    /**
     * Marks a record the store's migration just created as owed word of the
     * move. It goes out once the store has switched over.
     *
     * @throws DatastoreErrorException
     */
    public function owe(int $collaboratorId, int $propertyId): void
    {
        $this->properties->withUnrestrictedReads(function () use ($collaboratorId, $propertyId): void {
            /** @var array<mixed> $rows */
            $rows = $this->storeCollaborators->andWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
                ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
                ['column' => 'source', 'operator' => '=', 'value' => StoreCollaborator::SOURCE_MIGRATION],
            ]);

            foreach ($rows as $row) {
                if ($row instanceof StoreCollaborator && $row->getMoveEmailSentAt() === null) {
                    $this->storeCollaborators->update($row->getId(), ['moveEmailDueAt' => (new DateTime())->format('Y-m-d H:i:s')]);
                }
            }
        });
    }

    /**
     * Sends what the org's stores that have switched over owe, and tries
     * again for what could not go earlier. A store that has not switched
     * over keeps what it owes, and a failed or abandoned move never sends it.
     *
     * @return array{sent: int, failed: int, heldBack: int, settled: int} What became of each record that was due.
     * @throws DatastoreErrorException
     */
    public function sendDue(?DateTime $now = null): array
    {
        $now ??= new DateTime();

        return $this->properties->withUnrestrictedReads(function () use ($now): array {
            $tally = ['sent' => 0, 'failed' => 0, 'heldBack' => 0, 'settled' => 0];

            /** @var array<mixed> $rows */
            $rows = $this->storeCollaborators->andWhere([
                ['column' => 'moveEmailDueAt', 'operator' => '<=', 'value' => $now->format('Y-m-d H:i:s')],
            ]);

            if ($rows === []) {
                return $tally;
            }

            $switched = $this->switchedOver();

            try {
                $on = $this->setting->isOn();
            } catch (DatastoreErrorException $e) {
                // Nothing goes out and nothing is settled. What is owed stays
                // due, so the next sweep decides.
                $this->logger->warning('[moved-collaborator] Sent no move emails this sweep, because the setting could not be read: ' . $e->getMessage());

                return $tally;
            }

            foreach ($rows as $row) {
                if (!$row instanceof StoreCollaborator || !isset($switched[$row->getPropertyId()])) {
                    continue;
                }

                $tally[$on ? $this->sendOwed($row, $switched[$row->getPropertyId()], $now) : $this->settle($row)]++;
            }

            if (array_sum($tally) > 0) {
                $this->logger->info("[moved-collaborator] Move emails due: {$tally['sent']} sent, {$tally['failed']} failed, {$tally['heldBack']} held back, {$tally['settled']} no longer owed.");
            }

            return $tally;
        });
    }

    /**
     * Emails each of these collaborators that waits for the email, as the
     * merchant asked. One emailed before gets it only when the merchant asked
     * to send it again. Each is emailed once, however often the list names
     * them.
     *
     * @param int[] $collaboratorIds
     * @param bool $again Whether the merchant asked to send it again.
     * @return array<int, InviteOutcome> By collaborator id.
     * @throws DatastoreErrorException
     */
    public function sendOnRequest(array $collaboratorIds, bool $again = false): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $collaboratorIds), static fn (int $id): bool => $id > 0)));

        return $this->properties->withUnrestrictedReads(function () use ($ids, $again): array {
            $outcomes = [];
            $switched = $this->switchedOver();

            foreach ($ids as $id) {
                $row = $this->movedRow($id);
                $collaborator = $row === null ? null : $this->collaborator($id);

                if ($row === null || $collaborator === null) {
                    $outcomes[$id] = InviteOutcome::skipped(self::NOT_MOVED);
                    continue;
                }

                if (!isset($switched[$row->getPropertyId()])) {
                    $outcomes[$id] = InviteOutcome::skipped(self::NOT_SWITCHED_OVER);
                    continue;
                }

                if ($row->getMoveEmailSentAt() !== null && !$again) {
                    $outcomes[$id] = InviteOutcome::skipped(self::ALREADY_EMAILED);
                    continue;
                }

                $why = $this->whyNot($collaborator);
                $outcomes[$id] = $why === null
                    ? $this->deliver($collaborator, $row)
                    : InviteOutcome::skipped($why);
            }

            return $outcomes;
        });
    }

    /**
     * The organization's moved collaborators that wait for the email, each
     * with when it last went to them, if it has. A store that has not
     * switched over has nobody waiting yet.
     *
     * @return list<array{collaboratorId: int, emailedAt: ?DateTime}>
     * @throws DatastoreErrorException
     */
    public function waiting(): array
    {
        return $this->properties->withUnrestrictedReads(function (): array {
            /** @var array<int, ?DateTime> $moved */
            $moved = [];
            $switched = $this->switchedOver();

            /** @var array<mixed> $rows */
            $rows = $this->storeCollaborators->andWhere([['column' => 'source', 'operator' => '=', 'value' => StoreCollaborator::SOURCE_MIGRATION]]);

            foreach ($rows as $row) {
                if ($row instanceof StoreCollaborator && $row->getMergeInto() === null && isset($switched[$row->getPropertyId()])) {
                    $moved[$row->getCollaboratorId()] = $row->getMoveEmailSentAt();
                }
            }

            $waiting = [];

            foreach (array_chunk(array_keys($moved), self::CHUNK) as $chunk) {
                /** @var array<mixed> $found */
                $found = $this->collaborators->findMultiple($chunk);

                foreach ($found as $collaborator) {
                    if ($collaborator instanceof Collaborator && $this->whyNot($collaborator) === null) {
                        $waiting[] = ['collaboratorId' => $collaborator->getId(), 'emailedAt' => $moved[$collaborator->getId()] ?? null];
                    }
                }
            }

            usort($waiting, static fn (array $a, array $b): int => $a['collaboratorId'] <=> $b['collaboratorId']);

            return $waiting;
        });
    }

    /**
     * Why a moved collaborator doesn't wait for the email, or null when
     * they do.
     *
     * @throws DatastoreErrorException
     */
    protected function whyNot(Collaborator $collaborator): ?string
    {
        if ($collaborator->getStatus() !== 'active') {
            return self::NOT_ACTIVE;
        }

        return $this->accounts->hasAccount($collaborator->getId()) ? self::HAS_ACCOUNT : null;
    }

    /**
     * Sends a merchant's move email, and records it when it went. The first
     * one is the record's one delivery. One after that is what the merchant
     * asked for, so it makes a new delivery.
     *
     * @throws DatastoreErrorException
     */
    protected function deliver(Collaborator $collaborator, StoreCollaborator $row): InviteOutcome
    {
        $key = $row->getMoveEmailSentAt() === null ? $this->deliveryKey('moved-collaborator', $row) : null;
        $outcome = $this->sender->send($collaborator, $row->getPropertyId(), $key);

        if ($outcome->wasSent()) {
            $this->recordMoveEmail($row);
        }

        return $outcome;
    }

    /**
     * Tries one owed record, and says which tally it belongs in.
     *
     * The next try is set before this one starts, so a process that dies
     * while sending tries again later. Its delivery key keeps that from
     * reaching the person twice.
     *
     * @return 'sent'|'failed'|'heldBack'|'settled'
     */
    protected function sendOwed(StoreCollaborator $row, DateTime $switchedAt, DateTime $now): string
    {
        try {
            $send = $this->owedSend($row);

            if ($send === null) {
                return $this->settle($row);
            }

            if ($this->ranOut($row, $switchedAt, $now)) {
                $this->logger->warning('[moved-collaborator] Stopped trying a move email that could not go out. The merchant can send it from the Collaborators screen.', ['collaboratorId' => $row->getCollaboratorId()]);

                return $this->settle($row);
            }

            $this->storeCollaborators->update($row->getId(), [
                'moveEmailDueAt' => (clone $now)->modify('+' . self::RETRY_SECONDS . ' seconds')->format('Y-m-d H:i:s'),
            ]);

            $outcome = $send();
        } catch (\Throwable $e) {
            $this->logger->error('[moved-collaborator] Move email failed: ' . $e->getMessage(), ['collaboratorId' => $row->getCollaboratorId()]);

            return 'failed';
        }

        if ($outcome->wasSent()) {
            try {
                $row->getMergeInto() === null ? $this->recordMoveEmail($row) : $this->recordMergeRequest($row);
            } catch (\Throwable $e) {
                // Still owed. The next try names the same delivery.
                $this->logger->error('[moved-collaborator] A move email went out and could not be recorded: ' . $e->getMessage(), ['collaboratorId' => $row->getCollaboratorId()]);
            }

            return 'sent';
        }

        return $outcome->hasFailed() ? 'failed' : 'heldBack';
    }

    /**
     * What sending this owed record takes, or null when it no longer waits:
     * the person is gone, not active, or has a login, or the collaborator it
     * would merge into is gone. Those are left to the store.
     *
     * @return (callable(): InviteOutcome)|null
     * @throws DatastoreErrorException
     */
    protected function owedSend(StoreCollaborator $row): ?callable
    {
        $into = $row->getMergeInto();

        if ($into !== null) {
            $collaborator = $this->collaborator($into);

            return $collaborator === null ? null : fn (): InviteOutcome => $this->merges->send(
                $collaborator,
                $row->getCollaboratorId(),
                $row->getPropertyId(),
                $this->deliveryKey('collaborator-merge', $row)
            );
        }

        $collaborator = $this->collaborator($row->getCollaboratorId());

        if ($collaborator === null || $this->whyNot($collaborator) !== null) {
            return null;
        }

        return fn (): InviteOutcome => $this->sender->send($collaborator, $row->getPropertyId(), $this->deliveryKey('moved-collaborator', $row));
    }

    /**
     * Whether Siren has tried long enough, counted from the switch, or from
     * the record's landing when it came after the switch.
     */
    protected function ranOut(StoreCollaborator $row, DateTime $switchedAt, DateTime $now): bool
    {
        $from = max($switchedAt->getTimestamp(), $row->getCreatedDate()->getTimestamp());

        return $now->getTimestamp() - $from > self::GIVE_UP_SECONDS;
    }

    /**
     * Stops owing this record anything.
     *
     * @return 'settled'
     * @throws DatastoreErrorException
     */
    protected function settle(StoreCollaborator $row): string
    {
        $this->storeCollaborators->update($row->getId(), ['moveEmailDueAt' => null]);

        return 'settled';
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function recordMoveEmail(StoreCollaborator $row): void
    {
        $this->storeCollaborators->update($row->getId(), [
            'moveEmailSentAt' => (new DateTime())->format('Y-m-d H:i:s'),
            'moveEmailDueAt' => null,
        ]);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function recordMergeRequest(StoreCollaborator $row): void
    {
        $this->storeCollaborators->update($row->getId(), [
            'confirmationSentAt' => (new DateTime())->format('Y-m-d H:i:s'),
            'moveEmailDueAt' => null,
        ]);
    }

    /**
     * The name of a record's one delivery. The engine reaches the person once
     * under it, however many times it is tried.
     */
    protected function deliveryKey(string $purpose, StoreCollaborator $row): string
    {
        return $purpose . ':' . $this->tenant->getOrgId() . ':' . $row->getPropertyId() . ':' . $row->getCollaboratorId();
    }

    /**
     * When each of the org's stores that have switched over did, by Property
     * id, as the stores reported it. A store that started deleting its local
     * data had switched over, even with no time reported.
     *
     * @return array<int, DateTime>
     * @throws DatastoreErrorException
     */
    protected function switchedOver(): array
    {
        $switched = [];

        foreach ($this->states->forOrg($this->tenant->getOrgId()) as $propertyId => $state) {
            $at = $state->getCutOverAt() ?? $state->getLocalDataDeletedAt();

            if ($at !== null) {
                $switched[$propertyId] = $at;
            }
        }

        return $switched;
    }

    /**
     * The association a store's move gave this collaborator, when it gave
     * one and no merge waits on it.
     *
     * @throws DatastoreErrorException
     */
    protected function movedRow(int $collaboratorId): ?StoreCollaborator
    {
        /** @var array<mixed> $rows */
        $rows = $this->storeCollaborators->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'source', 'operator' => '=', 'value' => StoreCollaborator::SOURCE_MIGRATION],
        ]);

        foreach ($rows as $row) {
            if ($row instanceof StoreCollaborator && $row->getMergeInto() === null) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function collaborator(int $id): ?Collaborator
    {
        try {
            $collaborator = $this->collaborators->find($id);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $collaborator instanceof Collaborator ? $collaborator : null;
    }
}

<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Core\Core\Exceptions\BulkDeleteInterruptedException;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Models\PermanentDeletePolicy;
use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorBulkActionRequested;
use Siren\Collaborators\Core\Events\CollaboratorStatusChanged;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Collaborators\Core\Exceptions\CollaboratorDeletionRefusedException;
use Siren\Collaborators\Core\Interfaces\SignupEmailSender;
use Siren\Collaborators\Core\Enums\MembershipOutcome;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipChange;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Services\Exceptions\SignupEmailFailedException;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Core\Service\Services\StatusBulkActionService;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolverProviderService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;

/**
 * Owns the domain logic behind the collaborator bulk-action endpoint.
 *
 * The collaborator bulk endpoint carries far more than the shared status/delete
 * loop: program membership goes through the membership ledger one
 * collaborator at a time, with its own existence check and announcements,
 * features such as distributors add their own
 * membership actions through {@see CollaboratorBulkActionRequested}, and `sendSignupEmail`
 * loads each record and hands it to the platform's invite sender. Centralizing
 * that branching here keeps the REST controller thin — it only translates the
 * request into one call and maps failures to HTTP — and makes each side-effect
 * unit-testable without a request.
 *
 * The plain status-map / permanent_delete portion is delegated to the shared
 * {@see StatusBulkActionService} so that behavior stays identical across every
 * bulk controller.
 *
 * Invalid input is signalled by exception so the controller can map it to a
 * status code: {@see InvalidArgumentException} for a 400 (missing id / unknown
 * action), {@see RecordNotFoundException} for a 404 (the program or other
 * record named does not exist), and {@see SignupEmailFailedException} for a 502 (the invite
 * did not go out). Per-record failures inside a batch are tolerated: missing
 * records are skipped and datastore errors logged, so the returned count is the
 * number of records actually affected. The removals of a membership action are
 * announced once, after its loop, through the {@see \Siren\Collaborators\Core\Interfaces\LeaveAnnouncer},
 * and a failure of that one announcement propagates.
 *
 * @see \Siren\Collaborators\Rest\Service\CollaboratorBulkAction
 */
class CollaboratorBulkActionService
{
    /**
     * Actions whose effect is a plain status write, mapped to the status value.
     * Handled — together with `permanent_delete` — by the shared status service.
     */
    private const ACTION_STATUS_MAP = [
        'deactivate' => 'inactive',
        'restore' => 'inactive',
        'delete' => 'deleted',
    ];

    /**
     * Actions that can decide an application, mapped to the status value.
     * Each record is read before it changes, so the decision is announced
     * once for each applicant it approves or declines.
     */
    private const DECISION_STATUS_MAP = [
        'activate' => 'active',
        'reject' => 'rejected',
    ];

    protected CollaboratorDatastore $collaborators;
    protected ProgramDatastore $programs;
    protected StatusBulkActionService $statusBulkActions;
    protected EventStrategy $event;
    protected LoggerStrategy $logger;
    protected SignupEmailSender $inviteSender;
    protected ApplicationDecisions $decisions;
    protected UnitOfWork $unitOfWork;
    protected CollaboratorJoins $joins;

    public function __construct(
        CollaboratorDatastore              $collaborators,
        ProgramDatastore                   $programs,
        StatusBulkActionService            $statusBulkActions,
        EventStrategy                      $event,
        LoggerStrategy                     $logger,
        SignupEmailSender                  $inviteSender,
        ApplicationDecisions               $decisions,
        UnitOfWork                         $unitOfWork,
        CollaboratorJoins                  $joins,
        protected ProgramEligibilityResolverProviderService $eligibility,
        protected MembershipLedger         $ledger,
        protected \Siren\Collaborators\Core\Interfaces\LeaveAnnouncer $leaves,
        protected ?CurrentMemberId         $member = null,
        protected ?CollaboratorStatusFlips $statusFlips = null
    ) {
        $this->joins = $joins;
        $this->decisions = $decisions;
        $this->unitOfWork = $unitOfWork;
        $this->collaborators = $collaborators;
        $this->programs = $programs;
        $this->statusBulkActions = $statusBulkActions;
        $this->event = $event;
        $this->logger = $logger;
        $this->inviteSender = $inviteSender;
    }

    /**
     * Runs the requested bulk action against the given collaborator ids and
     * returns the number of records actually affected.
     *
     * `programId` is only consulted for the program membership actions, and a
     * value <= 0 for one of those is a bad request. Any other action is offered
     * to the features that add bulk actions, with the request's `$params`.
     *
     * @param array<int|string> $ids
     * @param array<string, mixed> $params The request's params, for actions another feature runs.
     * @throws InvalidArgumentException When a required id is missing or the action is unknown.
     * @throws CollaboratorDeletionRefusedException When a permanent delete names a collaborator who is still owed a payout.
     * @throws BulkDeleteInterruptedException When a collaborator's own check refuses after earlier ones were deleted.
     *                                        The message says which were deleted, which was refused and which were not tried.
     * @throws RecordNotFoundException  When a referenced record does not exist.
     * @throws SignupEmailFailedException When a signup email could not be sent.
     * @throws DeletionBlockedException When a permanent delete is refused.
     */
    public function apply(string $action, array $ids, int $programId = 0, array $params = []): int
    {
        switch ($action) {
            case 'addToProgram':
            case 'removeFromProgram':
                return $this->applyProgramAction($action, $ids, $programId);

            case 'sendSignupEmail':
                return $this->applySignupEmail($ids);

            case 'activate':
            case 'reject':
                return $this->applyDecision(self::DECISION_STATUS_MAP[$action], $this->withoutInvited($ids));

            case 'permanent_delete':
                // Ask about every collaborator before deleting any, so a refusal
                // here leaves the whole list as it was. The datastore asks again
                // for each one as it deletes, and a refusal then, such as a busy
                // feed lock, can come after earlier ones are gone. That one is
                // reported with what was deleted.
                $guard = new CollaboratorDeletionGuard($this->event);
                foreach ($ids as $id) {
                    $guard->assertCanDelete((int) $id);
                }

                // no break
            case 'deactivate':
            case 'restore':
            case 'delete':
                // An invited person becomes a collaborator only by accepting,
                // so no status is written to them here. Deleting one cancels
                // their invitation, which removes the record.
                $invited = $this->invitedAmong($ids);
                $cancelled = $action === 'delete' ? $this->cancelInvitations($invited) : 0;

                return $cancelled + $this->statusBulkActions->apply(
                    $this->collaborators,
                    $action,
                    array_values(array_diff(array_map('intval', $ids), $invited)),
                    self::ACTION_STATUS_MAP,
                    ['permanent_delete'],
                    // Only trashed collaborators go. Money still owed is refused above.
                    new PermanentDeletePolicy('collaborator', [self::ACTION_STATUS_MAP['delete']]),
                    // Each collaborator whose status was written is announced,
                    // with the status it held before. One that was skipped is not.
                    fn(int $id, string $status, ?string $previous = null) => $this->event->broadcast(
                        new CollaboratorStatusChanged($id, $status, $previous, $this->member?->get())
                    ),
                    null,
                    $this->statusFlips !== null ? $this->writeStatusWithMoney(...) : null
                );

            default:
                return $this->applyExtendedAction($action, $ids, $params);
        }
    }

    /**
     * Writes one collaborator's status, reading what she is paid before the
     * write and handing it back after, so a change out of approved releases
     * her money flip claim. Used only when the service holds the flips.
     *
     * The read, the write and the flip run in one unit of work for this
     * collaborator, as UpdateCollaborator runs them. A flip that fails undoes
     * her status and the failure reaches the bulk loop, which logs it and
     * leaves her out of the count. The other collaborators are not touched.
     *
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    protected function writeStatusWithMoney(int $id, string $status): bool
    {
        $flips = $this->statusFlips;
        assert($flips !== null);

        return $this->unitOfWork->run(function () use ($flips, $id, $status): bool {
            $record = $this->collaborators->find($id);
            $money = $flips->before($id, method_exists($record, 'getStatus') ? $record->getStatus() : null, $status);
            $this->collaborators->update($id, ['status' => $status]);
            $flips->after($money);

            return true;
        });
    }

    /**
     * Offers an action this domain does not run to the features that add
     * bulk actions, such as distributor membership. Their exceptions reach
     * the controller as if this service threw them. What the action adds
     * each collaborator to is announced once per collaborator. The
     * membership changes the feature recorded of its ledger calls are then
     * announced once, with the member's cause, when there are any.
     *
     * @param array<int|string> $ids
     * @param array<string, mixed> $params
     * @throws InvalidArgumentException When no feature runs the action.
     */
    private function applyExtendedAction(string $action, array $ids, array $params): int
    {
        // What each collaborator belongs to now, so what the action adds,
        // such as a distributor, is announced once per collaborator.
        $before = [];
        foreach ($ids as $id) {
            $before[] = $this->joins->snapshot((int) $id);
        }

        $request = new CollaboratorBulkActionRequested($action, $ids, $params);
        $this->event->broadcast($request);

        if (!$request->wasHandled()) {
            throw new InvalidArgumentException('Invalid action specified.');
        }

        $cause = $this->cause();
        foreach ($before as $memberships) {
            $this->joins->announceSince($memberships, $cause);
        }

        $changes = $request->getChanges();
        if ($changes !== []) {
            $this->leaves->announceChanges($changes, $cause);
        }

        return $request->getAffected();
    }

    /**
     * The ids that belong to someone only invited.
     *
     * @param array<int|string> $ids
     * @return list<int>
     */
    private function invitedAmong(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));

        if ($ids === []) {
            return [];
        }

        try {
            /** @var list<Collaborator> $invited */
            $invited = $this->collaborators->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $ids],
                ['column' => 'status', 'operator' => '=', 'value' => Collaborator::INVITED],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }

        return array_map(static fn(Collaborator $collaborator): int => $collaborator->getId(), $invited);
    }

    /**
     * The ids less those of anyone only invited.
     *
     * @param array<int|string> $ids
     * @return list<int>
     */
    private function withoutInvited(array $ids): array
    {
        return array_values(array_diff(array_map('intval', $ids), $this->invitedAmong($ids)));
    }

    /**
     * Cancels each invitation by removing its invited record, with the
     * programs, distributors and groups it was put in.
     *
     * @param list<int> $ids
     */
    private function cancelInvitations(array $ids): int
    {
        $cancelled = 0;

        foreach ($ids as $id) {
            try {
                $this->collaborators->delete($id);
                $cancelled++;
            } catch (RecordNotFoundException $e) {
                // Gone already.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $cancelled;
    }

    /**
     * Writes a status that can decide an application to each collaborator,
     * and announces the decision for each one it approves or declines. A
     * collaborator who already has the status is counted and left alone, so
     * approving someone already active sends nothing.
     *
     * Each collaborator's change runs in its own unit of work with the email
     * its decision queues, so on Siren Cloud the two are saved together, and
     * one that fails leaves the others standing.
     *
     * @param array<int|string> $ids
     */
    private function applyDecision(string $status, array $ids): int
    {
        $affected = 0;

        foreach ($ids as $id) {
            try {
                $this->unitOfWork->run(function () use ($id, $status): void {
                    $before = $this->collaborators->find((int) $id);

                    if (!$before instanceof Collaborator) {
                        throw new RecordNotFoundException('No collaborator with that id.');
                    }

                    if ($before->getStatus() !== $status) {
                        $money = $this->statusFlips?->before((int) $id, $before->getStatus(), $status);
                        $this->collaborators->update((int) $id, ['status' => $status]);
                        $this->statusFlips?->after($money);
                        $this->event->broadcast(new CollaboratorStatusChanged((int) $id, $status, $before->getStatus(), $this->member?->get()));
                        $this->decisions->announce($before);
                    }
                });

                $affected++;
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records silently.
            } catch (DatastoreErrorException $e) {
                // Includes a unit of work that failed, which saved nothing for this one.
                $this->logger->logException($e);
            }
        }

        return $affected;
    }

    /**
     * Adds or removes each collaborator through the membership ledger, one
     * call each, with the member whose request it is as the cause.
     *
     * An add is announced through {@see CollaboratorJoins} only when the
     * ledger wrote the row, which raises the membership event and, for an
     * active collaborator, the joined event. Someone already in the program
     * counts as a success with nothing announced.
     *
     * `removeFromProgram` leaves anyone a collaborator group enrolls
     * untouched, direct row included: nothing is announced, and they are not
     * counted. Every other collaborator given counts, a non-member included,
     * and each removal's change is collected. After the loop, the changes are
     * announced once through the leave announcer, which raises the removal
     * event for each row removed and the leave. That announcement is not
     * caught, so its failure reaches the caller after every removal stands.
     *
     * A collaborator who does not exist is skipped. One whose ledger call
     * fails is logged at error with the place and the collaborator, is not
     * counted, and the rest go on.
     *
     * @param array<int|string> $ids
     * @throws InvalidArgumentException When programId is missing.
     * @throws RecordNotFoundException  When the program does not exist.
     * @throws DatastoreErrorException  When the announcement after the loop fails.
     */
    private function applyProgramAction(string $action, array $ids, int $programId): int
    {
        if ($programId <= 0) {
            throw new InvalidArgumentException('programId is required for this action.');
        }

        try {
            $this->programs->find($programId);
        } catch (RecordNotFoundException $e) {
            throw new RecordNotFoundException('Program not found.');
        }

        $program = MembershipPlace::program($programId);
        $cause = $this->cause();
        $adding = $action === 'addToProgram';

        /** @var list<MembershipChange> $changes */
        $changes = [];
        $affected = 0;
        foreach ($ids as $id) {
            $collaboratorId = (int) $id;

            // A group enrolls them whatever happens to a direct row, so
            // leave everything as it is and report them as not removed.
            if (!$adding && $this->enrolledWithoutDirectRow($collaboratorId, $programId)) {
                continue;
            }

            try {
                if ($adding) {
                    $change = $this->ledger->add($program, [$collaboratorId], $cause);

                    if ($change->outcomeOf($collaboratorId) === MembershipOutcome::Added) {
                        $this->joins->announceGained($collaboratorId, [$programId], [], [], cause: $cause);
                    }
                } else {
                    $changes[] = $this->ledger->remove($program, [$collaboratorId], $cause);
                }
            } catch (RecordNotFoundException $e) {
                // The collaborator does not exist, so there is no one to change.
                continue;
            } catch (DatastoreErrorException $e) {
                // The one place a failure is caught and work goes on: a bulk
                // action reports this collaborator as failed and moves on.
                $this->logger->logException($e, 'Could not change the collaborator\'s program membership.', [
                    'placeType' => $program->type,
                    'placeId' => $program->id,
                    'collaboratorId' => $collaboratorId,
                ], LoggerLevel::Error);
                continue;
            }

            $affected++;
        }

        if ($changes !== []) {
            $this->leaves->announceChanges($changes, $cause);
        }

        return $affected;
    }

    /**
     * The cause of every membership change this request makes: the member
     * whose request it is, or a person with no id when none is signed in.
     */
    private function cause(): MembershipCause
    {
        return MembershipCause::person($this->member?->get());
    }

    /**
     * A site that can't read its groups, such as a connected site, treats the
     * direct row as the whole enrollment.
     */
    private function enrolledWithoutDirectRow(int $collaboratorId, int $programId): bool
    {
        try {
            return $this->eligibility->getProgramIdsEligibleWithoutDirectBinding($collaboratorId, [$programId]) !== [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }
    }

    /**
     * Sends each collaborator their account-setup invitation, and returns how
     * many actually went out.
     *
     * The count is deliveries, not records loaded. That distinction is the
     * whole point: the SaaS registered no sender and bound no mail transport,
     * yet this endpoint answered 200 with a count and the UI congratulated the
     * merchant on an email that never existed.
     *
     * A skip (the person already has an account, the site has registration
     * closed) is not a send and not a failure, so it simply does not count. A
     * failure — including a platform with no sender wired up at all — raises
     * {@see SignupEmailFailedException} so the controller answers with an error.
     *
     * Unlike the other bulk actions, this one calls the sender directly instead
     * of re-broadcasting {@see \Siren\Collaborators\Core\Events\CollaboratorAccountReady}.
     * That event is the fact that an account became ready, and re-announcing it
     * to resend an email also re-ran every other listener on it — a duplicate
     * activity note and a duplicate webhook for each resend.
     *
     * @param array<int|string> $ids
     * @throws SignupEmailFailedException When any invite failed to send.
     */
    private function applySignupEmail(array $ids): int
    {
        $sent = 0;
        $skipped = 0;
        $problems = [];

        foreach ($ids as $id) {
            try {
                $collaborator = $this->collaborators->find((int) $id);

                if (!$collaborator instanceof Collaborator) {
                    continue;
                }

                // Someone only invited gets their invitation again from the
                // list's Resend, not a signup email.
                if ($collaborator->getStatus() === Collaborator::INVITED) {
                    $skipped++;
                    continue;
                }

                $outcome = $this->inviteSender->send($collaborator);

                if ($outcome->wasSent()) {
                    $sent++;
                } elseif ($outcome->wasSkipped()) {
                    $skipped++;
                } else {
                    $problems[] = (string) $outcome->getReason();
                }
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records silently.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        if ($problems !== []) {
            $this->logger->error('Signup email bulk action could not send every invite.', [
                'sent' => $sent,
                'skipped' => $skipped,
                'problems' => $problems,
            ]);

            throw new SignupEmailFailedException(
                \esc_html($this->describeSignupEmailFailure($sent, $problems)),
                $sent, /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                count($problems) /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            );
        }

        return $sent;
    }

    /**
     * Turns the collected send problems into one sentence a person can act on.
     *
     * Distinct reasons are listed once: a misconfigured transport produces the
     * same message for every record in the batch, and repeating it fifty times
     * helps nobody.
     *
     * @param array<int, string> $problems
     */
    private function describeSignupEmailFailure(int $sent, array $problems): string
    {
        $reasons = array_values(array_unique(array_filter($problems)));
        $detail = $reasons === [] ? '' : ' ' . implode(' ', $reasons);

        if ($sent === 0) {
            return 'No signup emails were sent.' . $detail;
        }

        return 'Sent ' . $sent . ' signup email(s), but ' . count($problems) . ' could not be sent.' . $detail;
    }
}

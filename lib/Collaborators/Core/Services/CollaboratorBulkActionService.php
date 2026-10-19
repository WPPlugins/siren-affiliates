<?php

namespace Siren\Collaborators\Core\Services;

use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorAddedToProgram;
use Siren\Collaborators\Core\Events\CollaboratorBulkActionRequested;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
use Siren\Collaborators\Core\Interfaces\CollaboratorInviteSender;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\Exceptions\SignupEmailFailedException;
use Siren\Core\Service\Services\StatusBulkActionService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;

/**
 * Owns the domain logic behind the collaborator bulk-action endpoint.
 *
 * The collaborator bulk endpoint carries far more than the shared status/delete
 * loop: program membership is a junction-table write with its own existence
 * check and event broadcasts, features such as distributors add their own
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
 * number of records actually affected.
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
        'activate' => 'active',
        'deactivate' => 'inactive',
        'restore' => 'inactive',
        'delete' => 'deleted',
    ];

    protected CollaboratorDatastore $collaborators;
    protected ProgramDatastore $programs;
    protected StatusBulkActionService $statusBulkActions;
    protected EventStrategy $event;
    protected LoggerStrategy $logger;
    protected CollaboratorInviteSender $inviteSender;

    public function __construct(
        CollaboratorDatastore              $collaborators,
        ProgramDatastore                   $programs,
        StatusBulkActionService            $statusBulkActions,
        EventStrategy                      $event,
        LoggerStrategy                     $logger,
        CollaboratorInviteSender           $inviteSender
    ) {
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
     * @throws RecordNotFoundException  When a referenced record does not exist.
     * @throws SignupEmailFailedException When a signup email could not be sent.
     */
    public function apply(string $action, array $ids, int $programId = 0, array $params = []): int
    {
        switch ($action) {
            case 'addToProgram':
            case 'removeFromProgram':
                return $this->applyProgramAction($action, $ids, $programId);

            case 'sendSignupEmail':
                return $this->applySignupEmail($ids);

            case 'permanent_delete':
            case 'activate':
            case 'deactivate':
            case 'restore':
            case 'delete':
                return $this->statusBulkActions->apply(
                    $this->collaborators,
                    $action,
                    $ids,
                    self::ACTION_STATUS_MAP
                );

            default:
                return $this->applyExtendedAction($action, $ids, $params);
        }
    }

    /**
     * Offers an action this domain does not run to the features that add
     * bulk actions, such as distributor membership. Their exceptions reach
     * the controller as if this service threw them.
     *
     * @param array<int|string> $ids
     * @param array<string, mixed> $params
     * @throws InvalidArgumentException When no feature runs the action.
     */
    private function applyExtendedAction(string $action, array $ids, array $params): int
    {
        $request = new CollaboratorBulkActionRequested($action, $ids, $params);
        $this->event->broadcast($request);

        if (!$request->wasHandled()) {
            throw new InvalidArgumentException('Invalid action specified.');
        }

        return $request->getAffected();
    }

    /**
     * Adds/removes each collaborator to/from a program via the junction table,
     * broadcasting the corresponding membership event on success.
     *
     * A collaborator already in the program (DuplicateEntryException) counts as a
     * success for `addToProgram` but fires no event; for `removeFromProgram` it is
     * a no-op.
     *
     * @param array<int|string> $ids
     * @throws InvalidArgumentException When programId is missing.
     * @throws RecordNotFoundException  When the program does not exist.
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

        $affected = 0;
        foreach ($ids as $id) {
            try {
                if ($action === 'addToProgram') {
                    $this->collaborators->addCollaboratorToProgram((int) $id, $programId);
                    $this->event->broadcast(new CollaboratorAddedToProgram((int) $id, $programId));
                } else {
                    $this->collaborators->removeCollaboratorFromProgram((int) $id, $programId);
                    $this->event->broadcast(new CollaboratorRemovedFromProgram((int) $id, $programId));
                }
                $affected++;
            } catch (DuplicateEntryException $e) {
                // Only addCollaboratorToProgram declares this throw (remove never
                // does), so this branch is reached solely for `addToProgram`:
                // already-in-program still counts as a success, with no event.
                $affected++;
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records silently.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $affected;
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
                $sent,
                count($problems)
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

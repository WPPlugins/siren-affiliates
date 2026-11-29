<?php

namespace Siren\Collaborators\Service\Listeners;

use DateTime;
use Siren\Vendor\PHPNomad\Auth\Builders\JwtPayloadBuilder;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Events\CollaboratorApplied;
use Siren\Collaborators\Core\Interfaces\ApplicationEmailCopy;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Service\Emails\NewCollaboratorApprovalEmail;
use Siren\Jobs\Service\Services\EmailJobQueue;
use Siren\Programs\Core\Datastores\Program\ProgramDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\SignupMembershipClaims;
use Siren\Programs\Core\Models\Program;
use Siren\Collaborators\Core\Services\CollaboratorAliasGenerateService;
use Siren\Roles\Strategies\SirenUserLocatorStrategy;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * Confirms a new collaborator who followed the link in their confirmation
 * email.
 *
 * The collaborator moves from `unvalidated` to the status the signup asked
 * for, and gets a tracking alias. When that status waits for approval, each
 * program manager is sent "Action Required: New Collaborator" by an email
 * job, one job per manager. On Siren Cloud that is the merchant's applied
 * email to admins, which goes while the merchant has it switched on, and
 * not to an admin who switched it off for themselves
 * ({@see ApplicationEmailCopy::approvalRecipients()}). The job retries while the mail transport is
 * down, so a failed send no longer fails the confirmation. Only a job that
 * could not be queued does. On Siren Cloud the jobs are queued in the same
 * unit of work as the status change, so the two are saved together or not
 * at all.
 *
 * A signup from a Siren Cloud application form also names the application
 * it recorded. The approval link names it too, in the email job's data or
 * in the approval raised at once, so the approval decides that application.
 *
 * A signup from a Siren Cloud application form may also name distributors
 * and collaborator groups. Their ids pass on from the confirmation link to
 * the approval, in the email job's data or in the approval raised at once,
 * so the email can list them and approving adds them.
 *
 * A form that approves on signup raises the approval at once. The applicant
 * waits as `pending` until it runs, so the approval is announced, and the
 * approved email queued, the same way as when a manager approves.
 *
 * Confirming announces {@see CollaboratorApplied} first, once, since only
 * an `unvalidated` applicant is confirmed.
 *
 * @implements CanHandle<TokenActionSubmitted>
 */
class ValidateNewCollaborator implements CanHandle
{
    public function __construct(
        protected ProgramDatastore $programs,
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorAliasesDatastore $aliases,
        protected CollaboratorAliasGenerateService $generateService,
        protected LoggerStrategy $logger,
        protected SirenUserLocatorStrategy $managerLocator,
        protected EventStrategy $event,
        protected SignupFormTenantBinding $tenantBinding,
        protected EmailJobQueue $emails,
        protected ApplicationEmailCopy $copy
    )
    {
    }

    /**
     * Queues one manager's approval email. The key makes it one email per
     * collaborator and manager, so a confirmation that is repeated does not
     * send it twice.
     *
     * @param int[] $programIds
     * @param array<string, mixed> $tenantClaims
     * @param array<string, int[]> $memberships The distributor and group ids the signup names, when it names any.
     * @param array<string, int> $named The application the confirmation link named, under {@see SignupMembershipClaims::APPLICATION_KEY}, or nothing.
     */
    protected function queueApproval(TokenActionSubmitted $currentEvent, Collaborator $collaborator, array $programIds, array $tenantClaims, string $email, array $memberships = [], array $named = []): void
    {
        try {
            $this->emails->queue(
                'collaborator-approval:' . $collaborator->getId() . ':' . strtolower(trim($email)),
                NewCollaboratorApprovalEmail::KIND,
                $email,
                [
                    'collaboratorId' => $collaborator->getId(),
                    'programIds' => $programIds,
                    'tenantClaims' => $tenantClaims,
                ] + $memberships + $named
            );
        } catch (DatastoreErrorException|TaskDispatchFailedException $e) {
            $this->logger->logException($e, 'The new collaborator approval email could not be queued.');
            $currentEvent->setStatus(500);
        }
    }

    /**
     * Announces that a new applicant applied, with the collaborator as they
     * stand after confirming.
     *
     * @param int[] $programIds
     * @param array<string, int[]> $memberships The distributor and group ids the signup names, when it names any.
     * @param bool $awaitsApproval Whether they wait for a manager, rather than being approved on signup.
     * @throws DatastoreErrorException
     */
    protected function announceApplied(int $collaboratorId, array $programIds, array $memberships, bool $awaitsApproval = true): void
    {
        $confirmed = $this->collaborators->find($collaboratorId);

        if (!$confirmed instanceof Collaborator) {
            return;
        }

        $this->event->broadcast(new CollaboratorApplied(
            $confirmed,
            array_values(array_map('intval', $programIds)),
            array_values($memberships['distributorIds'] ?? []),
            array_values($memberships['groupIds'] ?? []),
            $awaitsApproval
        ));
    }

    protected function broadcastChangeAction(TokenActionSubmitted $currentEvent, JwtPayloadBuilder $builder, Collaborator $collaborator): void
    {
        $builder->setIssuer('siren-wordpress-plugin')->setSubject((string) $collaborator->getId());
        $subEvent = new TokenActionSubmitted($builder->build(), 200);
        $this->event->broadcast($subEvent);

        // Inherit status. This ensures error states bubble up.
        $currentEvent->setStatus($subEvent->getStatus());
    }

    public function handle(Event $event): void
    {
        $payload = $event->getPayload();
        try {
            if (Arr::get($payload, 'action') === 'confirm-new-collaborator') {

                try {
                    /**
                     * @var Collaborator $collaborator
                     */
                    $collaborator = $this->collaborators->find((int)($payload['sub'] ?? ''));

                    if($collaborator->getStatus() === 'unvalidated') {
                        // Update the Collaborator's status, now that they've validated their account.
                        // A form that approves on signup has them wait as
                        // pending for a moment. The approval below makes them
                        // active, so it is announced once, the way every
                        // other approval is.
                        $statusOnSignup = (string) ($payload['statusOnSignup'] ?? 'pending');
                        $this->collaborators->update(
                            $collaborator->getId(),
                            ['status' => $statusOnSignup === 'active' ? 'pending' : $statusOnSignup]
                        );

                        // Maybe create a tracking alias, if they don't already have one.
                        try {
                            $this->aliases->getAliasForCollaborator($collaborator->getId(), 'tracking');
                        } catch (RecordNotFoundException $exception) {
                            // Create the collaborator's tracking alias
                            $this->aliases->create([
                                'collaboratorId' => $collaborator->getId(),
                                'code' => $this->generateService->generateUniqueAlias('tracking'),
                                'type' => 'tracking'
                            ]);
                        }

                        /**
                         * @var Program[] $programs
                         */
                        $programs = $this->programs->findMultiple(Arr::cast(($payload['programs'] ?? []), 'integer'));

                        $memberships = SignupMembershipClaims::fromClaims($payload);

                        // They applied: a new applicant, now confirmed.
                        $this->announceApplied($collaborator->getId(), array_values(Arr::pluck($programs, 'id')), $memberships, $statusOnSignup !== 'active');

                        if ($statusOnSignup !== 'active') {
                            $emailAddresses = $this->copy->approvalRecipients(
                                $collaborator,
                                array_values(Arr::pluck($this->managerLocator->getProgramManagers(), 'email')),
                                array_values(Arr::pluck($programs, 'id')),
                                $memberships['distributorIds'] ?? [],
                                $memberships['groupIds'] ?? []
                            );

                            // On a multi-org platform the approval link must
                            // name the org it approves for. The job signs the
                            // link when it sends, and checks it runs for the
                            // same org. Nothing is added elsewhere.
                            $tenantClaims = $this->tenantBinding->getClaims();

                            // The approval link names the application the
                            // confirmation link named, when it named one.
                            $application = SignupMembershipClaims::applicationOf($payload);
                            $named = $application === null ? [] : [SignupMembershipClaims::APPLICATION_KEY => $application];

                            // Email each manager to request access.
                            foreach ($emailAddresses as $emailAddress) {
                                $this->queueApproval($event, $collaborator, array_values(Arr::pluck($programs, 'id')), $tenantClaims, $emailAddress, $memberships, $named);
                            }
                        } else {
                            // If we don't need to approve, just broadcast the event now.
                            $now = new DateTime();
                            $builder = (new JwtPayloadBuilder())
                                ->setExpirationTime((new DateTime())->modify('+1 day'))
                                ->setSubject((string) $collaborator->getId())
                                ->setNotBefore($now)
                                ->setIssuedAt($now)
                                ->set('action', 'approve-new-collaborator')
                                ->set('programs', Arr::pluck($programs, 'id'));

                            SignupMembershipClaims::onLink($builder, $memberships);
                            SignupMembershipClaims::onLinkApplication($builder, SignupMembershipClaims::applicationOf($payload));

                            foreach ($this->tenantBinding->getClaims() as $claim => $value) {
                                $builder->set($claim, $value);
                            }

                            $this->broadcastChangeAction($event, $builder, $collaborator);
                        }
                    }
                } catch (RecordNotFoundException $exception) {
                    $event->setStatus(500);
                    return;
                }
            }
        } catch (DatastoreErrorException $exception) {
            $event->setStatus(500);
            $this->logger->logException($exception);
        }
    }
}

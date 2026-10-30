<?php

namespace Siren\Programs\Service\Listeners;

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
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Service\Emails\ProgramChangeApprovalEmail;
use Siren\Jobs\Service\Services\EmailJobQueue;
use Siren\Programs\Core\Datastores\Program\ProgramDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Events\CollaboratorMembershipsNaming;
use Siren\Collaborators\Core\Services\SignupMembershipClaims;
use Siren\Programs\Core\Models\Program;
use Siren\Roles\Enums\Roles;
use Siren\Roles\Strategies\SirenUserLocatorStrategy;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * Handles an existing collaborator confirming a request to join more: the
 * programs a form names, and on Siren Cloud its distributors and groups.
 *
 * Only what they are not in yet counts. When the form approves existing
 * collaborators the approval is raised at once. Otherwise each program
 * manager is emailed an approval link. Either way the approval adds what was
 * asked for, and the collaborator is emailed what it added
 * ({@see \Siren\Collaborators\Service\Listeners\QueueApplicationDecisionEmails}).
 * The approval carries the request, the time its confirmation link was
 * signed, so that email goes once per request.
 *
 * @implements CanHandle<TokenActionSubmitted>
 */
class SubmitCollaboratorProgramChangeRequest implements CanHandle
{
    /** How many of the collaborator's programs to read when telling which requested ones are new. */
    protected const CURRENT_PROGRAMS = 500;

    public function __construct(
        protected ProgramDatastore $programs,
        protected CollaboratorDatastore $collaborators,
        protected LoggerStrategy $logger,
        protected SirenUserLocatorStrategy $managerLocator,
        protected EventStrategy $event,
        protected SignupFormTenantBinding $tenantBinding,
        protected EmailJobQueue $emails
    )
    {
    }

    /**
     * Queues one manager's approval email, sent and retried by an email job.
     *
     * The key holds the time the collaborator's confirmation link was signed,
     * so following the same link twice asks once, and a later request for
     * the same programs asks again.
     *
     * @param int[] $programIds
     * @param array<string, int[]> $memberships The new distributors and groups, keyed as {@see SignupMembershipClaims::fromClaims()} returns them.
     * @param array<string, mixed> $tenantClaims
     */
    protected function queueApproval(TokenActionSubmitted $currentEvent, string $request, Collaborator $collaborator, array $programIds, array $memberships, array $tenantClaims, string $email): void
    {
        try {
            $this->emails->queue(
                'collaborator-program-change:' . $collaborator->getId() . ':' . $request . ':' . strtolower(trim($email)),
                ProgramChangeApprovalEmail::KIND,
                $email,
                [
                    'collaboratorId' => $collaborator->getId(),
                    'programIds' => $programIds,
                    'tenantClaims' => $tenantClaims,
                    // The approval link carries it on, so the approved
                    // email goes once for this request.
                    'request' => $request,
                ] + $memberships
            );
        } catch (DatastoreErrorException|TaskDispatchFailedException $e) {
            $this->logger->logException($e, 'The program change approval email could not be queued.');
            $currentEvent->setStatus(500);
        }
    }

    /**
     * The distributors and groups a request names that the collaborator is
     * not in yet. Each domain says which ones they hold.
     *
     * @param array<string, int[]> $requested Keyed as {@see SignupMembershipClaims::fromClaims()} returns them.
     * @return array<string, int[]> The same keys, with only the new ids, and no key left empty.
     */
    protected function newMemberships(Collaborator $collaborator, array $requested): array
    {
        if ($requested === []) {
            return [];
        }

        $held = new CollaboratorMembershipsNaming($collaborator->getId());
        $this->event->broadcast($held);

        $kinds = [
            'distributorIds' => CollaboratorMembershipsNaming::DISTRIBUTORS,
            'groupIds' => CollaboratorMembershipsNaming::GROUPS,
        ];
        $new = [];

        foreach ($requested as $key => $ids) {
            $remaining = array_values(array_diff($ids, $held->getIds($kinds[$key] ?? '')));

            if ($remaining !== []) {
                $new[$key] = $remaining;
            }
        }

        return $new;
    }

    protected function broadcastChangeAction(TokenActionSubmitted $currentEvent, JwtPayloadBuilder $builder, Collaborator $collaborator): void
    {
        $builder->setIssuer('siren-wordpress-plugin')->setSubject((string) $collaborator->getId());
        $subEvent = new TokenActionSubmitted($builder->build(), 200);
        $this->event->broadcast($subEvent);

        // Inherit status. This ensures error states bubble up.
        $currentEvent->setStatus($subEvent->getStatus());
    }

    /**
     * Handles token action events for submitting collaborator program change requests.
     *
     * Processes "add-collaborator-to-programs" actions by identifying new programs the collaborator is not yet enrolled in, then either immediately broadcasts approval if approveOnSignup is true, or queues an email job per program manager asking for approval. Each email's approval link is signed when the job sends it and works for 24 hours from then.
     *
     * @param TokenActionSubmitted $event The event containing action, sub (collaborator ID), programs array, and optional approveOnSignup flag
     * @return void
     */
    public function handle(Event $event): void
    {
        $payload = $event->getPayload();
        try {
            if (Arr::get($payload, 'action') === 'add-collaborator-to-programs') {

                try {
                    /**
                     * @var Collaborator $collaborator
                     */
                    $collaborator = $this->collaborators->find((int)($payload['sub'] ?? ''));
                    $currentPrograms = Arr::pluck($this->programs->getCollaboratorPrograms($collaborator->getId(), self::CURRENT_PROGRAMS), 'id');

                    /**
                     * @var Program[] $newPrograms
                     */
                    $newPrograms = Arr::process($this->programs->findMultiple(Arr::cast(($payload['programs'] ?? []), 'integer')))
                        ->filter(fn(Program $program) => !in_array($program->getId(), $currentPrograms))
                        ->toArray();

                    // A Siren Cloud form's distributors and groups, less
                    // the ones they are in already.
                    $memberships = $this->newMemberships($collaborator, SignupMembershipClaims::fromClaims($payload));

                    // If nothing is new, get outta here.
                    if (empty($newPrograms) && $memberships === []) {
                        return;
                    }

                    // The request this answers: when its confirmation link
                    // was signed.
                    $request = is_numeric($payload['iat'] ?? null) ? (string) $payload['iat'] : bin2hex(random_bytes(8));

                    if(!($payload['approveOnSignup'] ?? true)) {
                        $emailAddresses = Arr::pluck($this->managerLocator->getUsersWithAllRoles(Roles::ProgramManager), 'email');

                        // On a multi-org platform the approval link must name
                        // the org it approves for. The job signs the link when
                        // it sends, and checks it runs for the same org.
                        $tenantClaims = $this->tenantBinding->getClaims();

                        // Email each manager to request access.
                        foreach ($emailAddresses as $emailAddress) {
                            $this->queueApproval($event, $request, $collaborator, array_values(Arr::pluck($newPrograms, 'id')), $memberships, $tenantClaims, $emailAddress);
                        }
                    } else{
                        // If we don't need to approve, just broadcast the event now.
                        $now = new DateTime();
                        $builder = (new JwtPayloadBuilder())
                            ->setExpirationTime((new DateTime())->modify('+1 day'))
                            ->setSubject((string) $collaborator->getId())
                            ->setNotBefore($now)
                            ->setIssuedAt($now)
                            ->set('action', 'approve-collaborator-programs')
                            ->set('programs', array_values(Arr::pluck($newPrograms, 'id')))
                            ->set('request', $request);

                        // A Siren Cloud form's distributors and groups ride along.
                        SignupMembershipClaims::onLink($builder, $memberships);

                        foreach ($this->tenantBinding->getClaims() as $claim => $value) {
                            $builder->set($claim, $value);
                        }

                        $this->broadcastChangeAction($event, $builder, $collaborator);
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

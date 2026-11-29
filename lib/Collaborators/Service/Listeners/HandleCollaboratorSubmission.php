<?php

namespace Siren\Collaborators\Service\Listeners;

use DateTime;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HashStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Email\Interfaces\EmailStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateException;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\SignupMembershipClaims;
use Siren\Collaborators\Service\Providers\CollaboratorSubmissionJwtProvider;

/**
 * @extends CanHandle<CollaboratorSubmissionReceived>
 */
class HandleCollaboratorSubmission implements CanHandle
{
    public function __construct(
        protected EventStrategy                     $event,
        protected CollaboratorDatastore             $collaborators,
        protected LoggerStrategy                    $logger,
        protected EmailStrategy                     $emailStrategy,
        protected HashStrategy                      $hashStrategy,
        protected DateFormatterService              $dateFormatterService,
        protected JwtService                        $jwt,
        protected CanRender                         $canRender,
        protected CollaboratorSubmissionJwtProvider $jwtProvider,
        protected CanResolvePaths                   $pathResolver,
        protected SignupFormTenantBinding           $tenantBinding
    )
    {
    }

    /**
     * @inheitDoc
     * @param CollaboratorSubmissionReceived $event
     * @throws DatastoreErrorException
     */
    public function handle(Event $event): void
    {
        if($event instanceof CollaboratorSubmissionReceived && $event->source === 'siren_rest_api') {
            try {
                $this->createJwtPayload(
                    $event->submissionBuilder->approveOnSignup,
                    $event->submissionBuilder->programIds,
                    $event->submissionBuilder->distributorIds,
                    $event->submissionBuilder->groupIds,
                    $event->submissionBuilder->confirmationPage,
                    $event->submissionBuilder->applicationId
                );

                try {
                    /**
                     * @var Collaborator $collaborator
                     */
                    $collaborator = $this->collaborators->findBy('email', $event->collaboratorBuilder->getEmail());

                    // Someone who was only invited signs up as if new.
                    if ($collaborator->getStatus() === Collaborator::INVITED) {
                        throw new RecordNotFoundException('Only invited.');
                    }

                    // If the collaborator exists, set the action to add to programs.
                    $this->jwtProvider->getBuilder()
                        ->setSubject($collaborator->getId())
                        ->set('action', 'add-collaborator-to-programs');
                } catch (RecordNotFoundException $e) {
                    // If the collaborator does not exist, set the collaborator as unvalidated until they have validated their account.
                    $this->jwtProvider->getBuilder()
                        ->set('statusOnSignup', $event->collaboratorBuilder->getStatus())
                        ->set('action', 'confirm-new-collaborator');

                    $event->collaboratorBuilder->setStatus('unvalidated');
                }
            }catch(TemplateException $e){
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Initializes the JWT payload to use in confirmation emails.
     *
     * A signup from a Siren Cloud application form may also name distributors
     * and collaborator groups. The link carries them on to the approval, so
     * the approval email can list them and approving adds them. A signup that
     * names none carries no claim for them.
     *
     * A Siren Cloud form also names the application it recorded. The link
     * carries it as the `application` claim
     * ({@see SignupMembershipClaims::APPLICATION}), so the confirmation marks
     * that application and no other, and the approval names it.
     *
     * A Siren Cloud form may also send its applicants to a confirmation page
     * on the merchant's own site. The link carries that page, so the
     * confirmation email, rendered later by a job, links there. A signup
     * that names none carries no claim for it.
     *
     * @param $approveOnSignup
     * @param $programs
     * @param int[] $distributors
     * @param int[] $groups
     */
    private function createJwtPayload($approveOnSignup, $programs, array $distributors = [], array $groups = [], ?string $confirmationPage = null, ?int $applicationId = null): void
    {
        $now = new DateTime();
        $this->jwtProvider->startOver()
            ->setExpirationTime((new DateTime())->modify('+1 day'))
            ->setIssuer('siren-wordpress-plugin')
            ->setNotBefore($now)
            ->setIssuedAt($now)
            ->set('approveOnSignup', $approveOnSignup)
            ->set('programs', $programs);

        if ($distributors !== []) {
            $this->jwtProvider->getBuilder()->set('distributors', array_values($distributors));
        }

        if ($groups !== []) {
            $this->jwtProvider->getBuilder()->set('groups', array_values($groups));
        }

        if ($confirmationPage !== null && $confirmationPage !== '') {
            $this->jwtProvider->getBuilder()->set('confirmationPage', $confirmationPage);
        }

        SignupMembershipClaims::onLinkApplication($this->jwtProvider->getBuilder(), $applicationId);

        // On a multi-org platform the confirmation link must name the org the
        // applicant applied to. A single-org platform adds nothing.
        foreach ($this->tenantBinding->getClaims() as $claim => $value) {
            $this->jwtProvider->getBuilder()->set($claim, $value);
        }
    }
}
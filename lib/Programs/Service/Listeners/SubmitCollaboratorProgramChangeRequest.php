<?php

namespace Siren\Programs\Service\Listeners;

use DateTime;
use Siren\Vendor\PHPNomad\Auth\Builders\JwtPayloadBuilder;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HashStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Email\Exceptions\EmailSendFailedException;
use Siren\Vendor\PHPNomad\Email\Interfaces\EmailStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Programs\Core\Datastores\Program\ProgramDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;
use Siren\Roles\Enums\Roles;
use Siren\Roles\Strategies\SirenUserLocatorStrategy;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * @extends CanHandle<TokenActionSubmitted>
 */
class SubmitCollaboratorProgramChangeRequest implements CanHandle
{
    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;
    protected ProgramDatastore $programs;
    protected EmailStrategy $emailStrategy;
    protected SignupEmailTemplates $templates;
    protected SignupEmailEnvelope $envelope;
    protected SignupFormTenantBinding $tenantBinding;
    protected CanRender $canRender;
    protected DateFormatterService $dateFormatterService;
    protected SirenUserLocatorStrategy $managerLocator;
    protected HashStrategy $hashStrategy;
    protected JwtService $jwt;
    protected EventStrategy $event;

    public function __construct(
        ProgramDatastore         $programs,
        CollaboratorDatastore    $collaborators,
        LoggerStrategy           $logger,
        EmailStrategy            $emailStrategy,
        HashStrategy             $hashStrategy,
        SirenUserLocatorStrategy $managerLocator,
        DateFormatterService     $dateFormatterService,
        JwtService               $jwt,
        CanRender                $canRender,
        SignupEmailTemplates     $templates,
        EventStrategy            $event,
        SignupFormTenantBinding  $tenantBinding,
        SignupEmailEnvelope $envelope
    )
    {
        $this->event = $event;
        $this->jwt = $jwt;
        $this->managerLocator = $managerLocator;
        $this->hashStrategy = $hashStrategy;
        $this->dateFormatterService = $dateFormatterService;
        $this->canRender = $canRender;
        $this->templates = $templates;
        $this->tenantBinding = $tenantBinding;
        $this->envelope = $envelope;
        $this->emailStrategy = $emailStrategy;
        $this->logger = $logger;
        $this->collaborators = $collaborators;
        $this->programs = $programs;
    }

    protected function sendApproval(TokenActionSubmitted $currentEvent, Collaborator $collaborator, array $programs, JwtPayloadBuilder $builder, string $email)
    {
        $payload = $builder->setIssuer($email)->build();
        $token = $this->jwt->encodeJwt($payload);

        // The HTML content type, plus whatever the platform adds, such as a
        // Reply-To on Siren Cloud.
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        foreach ($this->envelope->headers(SignupEmailTemplates::APPROVE_CHANGES, $collaborator) as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        try {
            $this->emailStrategy->send(
                [$email],
                $this->envelope->subject(SignupEmailTemplates::APPROVE_CHANGES, "Action Required: Collaborator Requested Access To New Programs"),
                $this->canRender->render(
                    $this->templates->getPath(SignupEmailTemplates::APPROVE_CHANGES),
                    $this->envelope->variables(SignupEmailTemplates::APPROVE_CHANGES) + ['token' => $token, 'collaborator' => $collaborator, 'newPrograms' => $programs]
                ),
                $headers
            );
        } catch (EmailSendFailedException $e) {
            $this->logger->warning('Failed to send validation email.');
            $currentEvent->setStatus(500);
        } catch (TemplateNotFound $e) {
            $this->logger->logException($e);
            $currentEvent->setStatus(500);
        }
    }

    protected function broadcastChangeAction(TokenActionSubmitted $currentEvent, JwtPayloadBuilder $builder, Collaborator $collaborator)
    {
        $builder->setIssuer('siren-wordpress-plugin')->setSubject($collaborator->getId());
        $subEvent = new TokenActionSubmitted($builder->build(), 200);
        $this->event->broadcast($subEvent);

        // Inherit status. This ensures error states bubble up.
        $currentEvent->setStatus($subEvent->getStatus());
    }

    /**
     * Handles token action events for submitting collaborator program change requests.
     *
     * Processes "add-collaborator-to-programs" actions by identifying new programs the collaborator is not yet enrolled in, then either immediately broadcasts approval if approveOnSignup is true, or sends email notifications to all program managers requesting approval via JWT token links that expire in 24 hours.
     *
     * @param Event $event The TokenActionSubmitted event containing action, sub (collaborator ID), programs array, and optional approveOnSignup flag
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
                    $collaborator = $this->collaborators->find((int)Arr::get($payload, 'sub', ''));
                    $currentPrograms = Arr::pluck($this->programs->getCollaboratorPrograms($collaborator->getId()), 'id');

                    /**
                     * @var Program[] $newPrograms
                     */
                    $newPrograms = Arr::process($this->programs->findMultiple(Arr::cast(Arr::get($payload, 'programs', []), 'integer')))
                        ->filter(fn(Program $program) => !in_array($program->getId(), $currentPrograms))
                        ->toArray();

                    // If we don't have new programs, get outta here.
                    if (empty($newPrograms)) {
                        return;
                    }

                    // Build the jwt payload
                    $now = new DateTime();
                    $builder = (new JwtPayloadBuilder())
                        ->setExpirationTime((new DateTime())->modify('+1 day'))
                        ->setSubject($collaborator->getId())
                        ->setNotBefore($now)
                        ->setIssuedAt($now)
                        ->set('action', 'approve-collaborator-programs')
                        ->set('programs', Arr::pluck($newPrograms, 'id'));

                    // On a multi-org platform the approval link must name the
                    // org it approves for. Nothing is added elsewhere.
                    foreach ($this->tenantBinding->getClaims() as $claim => $value) {
                        $builder->set($claim, $value);
                    }

                    if(!Arr::get($payload, 'approveOnSignup', true)) {
                        $emailAddresses = Arr::pluck($this->managerLocator->getUsersWithAllRoles(Roles::ProgramManager), 'email');

                        // Email each manager to request access.
                        foreach ($emailAddresses as $emailAddress) {
                            $this->sendApproval($event, $collaborator, $newPrograms, $builder, $emailAddress);
                        }
                    } else{
                        // If we don't need to approve, just broadcast the event now.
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
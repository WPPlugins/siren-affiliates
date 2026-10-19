<?php

namespace Siren\Collaborators\Service\Listeners;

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
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Programs\Core\Datastores\Program\ProgramDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;
use Siren\Collaborators\Core\Services\CollaboratorAliasGenerateService;
use Siren\Roles\Enums\Roles;
use Siren\Roles\Strategies\SirenUserLocatorStrategy;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * @extends CanHandle<TokenActionSubmitted>
 */
class ValidateNewCollaborator implements CanHandle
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
    protected CollaboratorAliasesDatastore $aliases;
    protected CollaboratorAliasGenerateService $generateService;

    public function __construct(
        ProgramDatastore                 $programs,
        CollaboratorDatastore            $collaborators,
        CollaboratorAliasesDatastore     $aliases,
        CollaboratorAliasGenerateService $generateService,
        LoggerStrategy                   $logger,
        EmailStrategy                    $emailStrategy,
        HashStrategy                     $hashStrategy,
        SirenUserLocatorStrategy         $managerLocator,
        DateFormatterService             $dateFormatterService,
        JwtService                       $jwt,
        CanRender                        $canRender,
        SignupEmailTemplates             $templates,
        EventStrategy                    $event,
        SignupFormTenantBinding          $tenantBinding,
        SignupEmailEnvelope $envelope
    )
    {
        $this->generateService = $generateService;
        $this->aliases = $aliases;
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
        foreach ($this->envelope->headers(SignupEmailTemplates::APPROVE_NEW, $collaborator) as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        try {
            $this->emailStrategy->send(
                [$email],
                $this->envelope->subject(SignupEmailTemplates::APPROVE_NEW, "Action Required: New Collaborator"),
                $this->canRender->render(
                    $this->templates->getPath(SignupEmailTemplates::APPROVE_NEW),
                    $this->envelope->variables(SignupEmailTemplates::APPROVE_NEW) + ['token' => $token, 'collaborator' => $collaborator, 'programs' => $programs]
                ),
                $headers
            );
        } catch (EmailSendFailedException $e) {
            $this->logger->warning('Failed to send new collaborator validation email.');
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

    public function handle(Event $event): void
    {
        $payload = $event->getPayload();
        try {
            if (Arr::get($payload, 'action') === 'confirm-new-collaborator') {

                try {
                    /**
                     * @var Collaborator $collaborator
                     */
                    $collaborator = $this->collaborators->find((int)Arr::get($payload, 'sub', ''));

                    if($collaborator->getStatus() === 'unvalidated') {
                        // Update the Collaborator's status, now that they've validated their account.
                        $this->collaborators->update(
                            $collaborator->getId(),
                            ['status' => Arr::get($payload, 'statusOnSignup', 'pending')]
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
                        $programs = $this->programs->findMultiple(Arr::cast(Arr::get($payload, 'programs', []), 'integer'));

                        // Build the jwt payload
                        $now = new DateTime();
                        $builder = (new JwtPayloadBuilder())
                            ->setExpirationTime((new DateTime())->modify('+1 day'))
                            ->setSubject($collaborator->getId())
                            ->setNotBefore($now)
                            ->setIssuedAt($now)
                            ->set('action', 'approve-new-collaborator')
                            ->set('programs', Arr::pluck($programs, 'id'));

                        // On a multi-org platform the approval link must name
                        // the org it approves for. Nothing is added elsewhere.
                        foreach ($this->tenantBinding->getClaims() as $claim => $value) {
                            $builder->set($claim, $value);
                        }

                        if (Arr::get($payload, 'statusOnSignup', 'pending') !== 'active') {
                            $emailAddresses = Arr::pluck($this->managerLocator->getUsersWithAllRoles(Roles::ProgramManager), 'email');

                            // Email each manager to request access.
                            foreach ($emailAddresses as $emailAddress) {
                                $this->sendApproval($event, $collaborator, $programs, $builder, $emailAddress);
                            }
                        } else {
                            // If we don't need to approve, just broadcast the event now.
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
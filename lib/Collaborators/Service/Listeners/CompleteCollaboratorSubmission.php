<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Core\Facades\PathResolver;
use Siren\Vendor\PHPNomad\Email\Exceptions\EmailSendFailedException;
use Siren\Vendor\PHPNomad\Email\Interfaces\EmailStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateException;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Providers\CollaboratorSubmissionJwtProvider;

/**
 * @extends CanHandle<CollaboratorSubmissionComplete>
 */
class CompleteCollaboratorSubmission implements CanHandle
{
    public function __construct(
        protected CollaboratorSubmissionJwtProvider $jwtProvider,
        protected JwtService $jwt,
        protected EmailStrategy $emailStrategy,
        protected LoggerStrategy $logger,
        protected CanRender $canRender,
        protected PathResolver $pathResolver
    )
    {

    }

    public function handle(Event $event): void
    {
        if ($event instanceof CollaboratorSubmissionComplete && $event->source === 'siren_rest_api') {
            $payload = $this->jwtProvider->getBuilder()->setSubject($event->collaborator->getId())->build();

            if(Arr::get($payload, 'action') === 'add-collaborator-to-programs'){
                $this->sendExistingCollaboratorValidationEmail($payload, $event->collaborator);
            }

            if(Arr::get($payload, 'action') === 'confirm-new-collaborator') {
                $this->sendNewCollaboratorValidationEmail($payload, $event->collaborator);
            }
        }
    }


    /**
     * Sends an email to confirm the current collaborator meant to update their account.
     *
     * @param array $payload
     * @param Collaborator $collaborator
     * @return void
     */
    protected function sendExistingCollaboratorValidationEmail(array $payload, Collaborator $collaborator): void
    {
        try {
            $jwt = $this->jwt->encodeJwt($payload);
            $this->emailStrategy->send(
                [$collaborator->getEmail()],
                "Action Required: Validate Updates To Your Account",
                $this->canRender->render(
                    $this->pathResolver->getPath('wpl::public/templates/email/validate-existing-collaborator-submission'),
                    ['payload' => $payload, 'jwt' => $jwt, 'collaborator' => $collaborator]
                ),
                ['Content-Type: text/html; charset=UTF-8']
            );
        } catch (EmailSendFailedException $e) {
        } catch (TemplateException $e) {
            $this->logger->logException($e);
        }
    }


    /**
     * Sends an email to confirm the new collaborator meant to register an account.
     *
     * @param array $payload
     * @param Collaborator $collaborator
     * @return void
     */
    protected function sendNewCollaboratorValidationEmail(array $payload, Collaborator $collaborator): void
    {
        try {
            $jwt = $this->jwt->encodeJwt($payload);
            $this->emailStrategy->send(
                [$collaborator->getEmail()],
                "Action Required: Validate New Account",
                $this->canRender->render(
                    $this->pathResolver->getPath('wpl::public/templates/email/validate-new-collaborator-submission'),
                    ['payload' => $payload, 'jwt' => $jwt, 'collaborator' => $collaborator]
                ),
                ['Content-Type: text/html; charset=UTF-8']
            );
        } catch (EmailSendFailedException $e) {
        } catch (TemplateException $e) {
            $this->logger->logException($e);
        }
    }
}

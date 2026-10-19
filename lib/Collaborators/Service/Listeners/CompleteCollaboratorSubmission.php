<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Email\Exceptions\EmailSendFailedException;
use Siren\Vendor\PHPNomad\Email\Interfaces\EmailStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateException;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Providers\CollaboratorSubmissionJwtProvider;
use Siren\EventForwarding\Core\Services\EventOriginContext;

/**
 * Sends the email that asks a collaborator who signed up through Siren's own
 * form to confirm their account.
 *
 * A connected site also hears the sign-ups made on Siren Cloud, raised again
 * from Cloud's webhook. Cloud sent their email already, and the token this
 * would sign names Cloud's collaborator ID, so it does nothing for them.
 *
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
        protected SignupEmailTemplates $templates,
        protected SignupEmailEnvelope $envelope,
        protected EventOriginContext $origin
    )
    {

    }

    public function handle(Event $event): void
    {
        if ($this->origin->isRaisingFromCloud()) {
            return;
        }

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
                $this->envelope->subject(SignupEmailTemplates::VALIDATE_EXISTING, "Action Required: Validate Updates To Your Account"),
                $this->canRender->render(
                    $this->templates->getPath(SignupEmailTemplates::VALIDATE_EXISTING),
                    $this->envelope->variables(SignupEmailTemplates::VALIDATE_EXISTING)
                        + ['payload' => $payload, 'jwt' => $jwt, 'collaborator' => $collaborator]
                ),
                $this->headers(SignupEmailTemplates::VALIDATE_EXISTING, $collaborator)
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
                $this->envelope->subject(SignupEmailTemplates::VALIDATE_NEW, "Action Required: Validate New Account"),
                $this->canRender->render(
                    $this->templates->getPath(SignupEmailTemplates::VALIDATE_NEW),
                    $this->envelope->variables(SignupEmailTemplates::VALIDATE_NEW)
                        + ['payload' => $payload, 'jwt' => $jwt, 'collaborator' => $collaborator]
                ),
                $this->headers(SignupEmailTemplates::VALIDATE_NEW, $collaborator)
            );
        } catch (EmailSendFailedException $e) {
        } catch (TemplateException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * The HTML content type, plus whatever the platform adds, such as a
     * Reply-To on Siren Cloud.
     *
     * @return string[]
     */
    protected function headers(string $template, Collaborator $collaborator): array
    {
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        foreach ($this->envelope->headers($template, $collaborator) as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        return $headers;
    }
}

<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Emails\CollaboratorConfirmationEmail;
use Siren\Collaborators\Service\Providers\CollaboratorSubmissionJwtProvider;
use Siren\EventForwarding\Core\Services\EventOriginContext;
use Siren\Jobs\Service\Services\EmailJobQueue;

/**
 * Queues the email that asks a collaborator who signed up through Siren's own
 * form to confirm their account.
 *
 * An email job sends it ({@see CollaboratorConfirmationEmail}), and tries
 * again while the mail transport is down, so the form's "check your inbox"
 * holds even when the first send fails. The job stores the link's claims
 * without their times and signs the link when it sends, so a link sent on a
 * later try still works for a day.
 *
 * A connected site also hears the sign-ups made on Siren Cloud, raised again
 * from Cloud's webhook. Cloud sent their email already, and the token this
 * would sign names Cloud's collaborator ID, so it does nothing for them.
 *
 * @implements CanHandle<CollaboratorSubmissionComplete>
 */
class CompleteCollaboratorSubmission implements CanHandle
{
    public function __construct(
        protected CollaboratorSubmissionJwtProvider $jwtProvider,
        protected LoggerStrategy $logger,
        protected EventOriginContext $origin,
        protected SignupFormTenantBinding $tenantBinding,
        protected EmailJobQueue $emails
    )
    {

    }

    public function handle(Event $event): void
    {
        if ($this->origin->isRaisingFromCloud()) {
            return;
        }

        if ($event->source === 'siren_rest_api') {
            $payload = $this->jwtProvider->getBuilder()->setSubject((string) $event->collaborator->getId())->build();
            $action = Arr::get($payload, 'action');

            if ($action === 'add-collaborator-to-programs' || $action === 'confirm-new-collaborator') {
                $this->queueConfirmation($payload, $event->collaborator);
            }
        }
    }

    /**
     * Queues the confirmation email for this submission. The key holds the
     * time the submission's link was first signed, so the same submission
     * heard twice sends one email, and a later one sends another.
     *
     * @param array<string, mixed> $payload The link's claims.
     */
    protected function queueConfirmation(array $payload, Collaborator $collaborator): void
    {
        $submitted = is_numeric($payload['iat'] ?? null) ? (string) $payload['iat'] : bin2hex(random_bytes(8));
        $claims = array_diff_key($payload, array_flip([...CollaboratorConfirmationEmail::TIMED_CLAIMS, 'sub']));

        try {
            $this->emails->queue(
                'collaborator-confirmation:' . $collaborator->getId() . ':' . $submitted,
                CollaboratorConfirmationEmail::KIND,
                (string) $collaborator->getEmail(),
                [
                    'collaboratorId' => $collaborator->getId(),
                    'claims' => $claims,
                    'tenantClaims' => $this->tenantBinding->getClaims(),
                ]
            );
        } catch (DatastoreErrorException|TaskDispatchFailedException $e) {
            $this->logger->logException($e, 'The collaborator confirmation email could not be queued.');
        }
    }
}

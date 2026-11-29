<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Services\ApplicationDecisions;
use Siren\Collaborators\Core\Services\SignupMembershipClaims;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * Approves a new collaborator on the `approve-new-collaborator` action: the
 * approval link a manager is emailed, the Applications card on the
 * collaborator's page in Siren Cloud, and approval on signup.
 *
 * {@see ApplicationDecisions} makes them active and announces the approval
 * once. A second press of the link finds them active already, so it sends
 * nothing again.
 *
 * @implements CanHandle<TokenActionSubmitted>
 */
class SetupApprovedCollaboratorAccount implements CanHandle
{
    public function __construct(
        protected ApplicationDecisions $decisions,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param TokenActionSubmitted $event
     */
    public function handle(Event $event): void
    {
        $payload = $event->getPayload();

        if (Arr::get($payload, 'action') !== 'approve-new-collaborator') {
            return;
        }

        try {
            // The link names the programs the approval gives, which the
            // approved email's `programs` setting is judged on (RB2-6).
            $programs = Arr::get($payload, 'programs');

            // A link from a Siren Cloud form, and the Applications card,
            // name the application the approval decides.
            $this->decisions->approve(
                (int) Arr::get($payload, 'sub', ''),
                is_array($programs) ? array_values(array_filter(array_map('intval', $programs), static fn(int $id): bool => $id > 0)) : null,
                SignupMembershipClaims::applicationOf($payload)
            );
        } catch (RecordNotFoundException $exception) {
            $event->setStatus(500);
        } catch (DatastoreErrorException $exception) {
            $event->setStatus(500);
            $this->logger->logException($exception);
        }
    }
}

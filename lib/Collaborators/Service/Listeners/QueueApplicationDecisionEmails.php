<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\Collaborators\Core\Events\CollaboratorApplicationDeclined;
use Siren\Collaborators\Core\Interfaces\ApplicationEmailCopy;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\SignupMembershipClaims;
use Siren\Collaborators\Service\Emails\CollaboratorApprovedEmail;
use Siren\Collaborators\Service\Emails\CollaboratorChangesApprovedEmail;
use Siren\Collaborators\Service\Emails\CollaboratorDeclinedEmail;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Jobs\Service\Services\EmailJobQueue;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * Queues the email that tells an applicant the decision on their
 * application, as an email job that retries while the mail transport is
 * down:
 *
 * - The approved email, on {@see CollaboratorAccountReady}.
 * - The declined email, on {@see CollaboratorApplicationDeclined}.
 * - The approved-for-more email, when an existing collaborator's request to
 *   join more programs, distributors or groups is approved
 *   (`approve-collaborator-programs`).
 *
 * Each key names the moment and the recipient, so the approved and declined
 * emails go once per collaborator, and the approved-for-more email once per
 * request. A second press of an approval link sends nothing.
 *
 * The approved and declined emails go only when the platform says they
 * should ({@see ApplicationEmailCopy}). On Siren Cloud a merchant can switch
 * either off, and a collaborator can switch either off for themselves. The
 * approved-for-more email also gives way there, to the joined email that
 * the same approval raises, so the collaborator gets one email.
 *
 * On Siren Cloud the job is queued in the unit of work that changed the
 * status. An email that cannot be queued fails that unit of work, so the
 * decision is undone with it rather than saved without its email.
 *
 * @implements CanHandle<CollaboratorAccountReady|CollaboratorApplicationDeclined|TokenActionSubmitted>
 */
class QueueApplicationDecisionEmails implements CanHandle
{
    public function __construct(
        protected EmailJobQueue $emails,
        protected SignupFormTenantBinding $tenantBinding,
        protected CollaboratorDatastore $collaborators,
        protected UnitOfWork $unitOfWork,
        protected LoggerStrategy $logger,
        protected ApplicationEmailCopy $copy
    ) {
    }

    public function handle(Event $event): void
    {
        if ($event instanceof CollaboratorAccountReady) {
            // The programs the approval gave decide the approved email's
            // `programs` setting, and ride with its job so the send judges
            // the same ones (RB2-6). The application it decided rides with
            // it too, whatever the rule's settings are now, since a merchant
            // can narrow the email to a form before it sends.
            $added = $event->programIds === null ? [] : ['programIds' => $event->programIds];
            $applicationId = $this->copy->decidedApplication($event);

            if ($applicationId !== null) {
                $added['applicationId'] = $applicationId;
            }

            if ($this->copy->sends(SignupEmailTemplates::APPROVED, $event->getCollaborator(), $added)) {
                $this->queue('collaborator-approved', CollaboratorApprovedEmail::KIND, $event->getCollaborator(), '', $added);
            }
        } elseif ($event instanceof CollaboratorApplicationDeclined) {
            if ($this->copy->sends(SignupEmailTemplates::DECLINED, $event->collaborator)) {
                $this->queue('collaborator-declined', CollaboratorDeclinedEmail::KIND, $event->collaborator);
            }
        } elseif ($event instanceof TokenActionSubmitted) {
            $this->queueChangesApproved($event);
        }
    }

    /**
     * Queues the approved-for-more email for an approved request, naming
     * what it added. A request that added nothing, or a collaborator who is
     * not active, gets nothing.
     */
    protected function queueChangesApproved(TokenActionSubmitted $event): void
    {
        $payload = $event->getPayload();

        if (Arr::get($payload, 'action') !== 'approve-collaborator-programs' || $event->getStatus() >= 400) {
            return;
        }

        $added = ['programIds' => $this->ids($payload['programs'] ?? [])] + SignupMembershipClaims::fromClaims($payload);

        if (array_merge(...array_values($added)) === []) {
            return;
        }

        try {
            $collaborator = $this->collaborators->find((int) ($payload['sub'] ?? 0));
        } catch (RecordNotFoundException $e) {
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'The approved-for-more email could not be queued.');
            $event->setStatus(500);

            return;
        }

        if (!$collaborator instanceof Collaborator || $collaborator->getStatus() !== 'active') {
            return;
        }

        if (!$this->copy->sends(SignupEmailTemplates::CHANGES_APPROVED, $collaborator, $added)) {
            return;
        }

        // The request the approval answers: the time its confirmation link
        // was signed, which every manager's approval link carries on. An
        // older link without it is told apart by what it adds.
        $request = is_scalar($payload['request'] ?? null) && (string) $payload['request'] !== ''
            ? (string) $payload['request']
            : sha1((string) json_encode($added));

        if (!$this->queue('collaborator-changes-approved', CollaboratorChangesApprovedEmail::KIND, $collaborator, $request, $added)) {
            $event->setStatus(500);
        }
    }

    /**
     * @param array<string, int[]|int> $data
     * @return bool Whether the email was queued, or was queued already.
     */
    protected function queue(string $moment, string $kind, Collaborator $collaborator, string $request = '', array $data = []): bool
    {
        $recipient = trim((string) $collaborator->getEmail());

        if ($recipient === '') {
            return true;
        }

        $key = $moment . ':' . $collaborator->getId() . ($request === '' ? '' : ':' . $request) . ':' . strtolower($recipient);

        try {
            $this->emails->queue($key, $kind, $recipient, [
                'collaboratorId' => $collaborator->getId(),
                'tenantClaims' => $this->tenantBinding->getClaims(),
            ] + $data);

            return true;
        } catch (DatastoreErrorException|TaskDispatchFailedException $e) {
            $this->logger->logException($e, 'The application decision email could not be queued.');
            $this->unitOfWork->fail($e);

            return false;
        }
    }

    /**
     * @return list<int>
     */
    protected function ids(mixed $values): array
    {
        return array_values(array_filter(Arr::cast(Arr::wrap($values), 'integer'), static fn(int $id): bool => $id > 0));
    }
}

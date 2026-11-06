<?php

namespace Siren\Collaborators\Service\Executors;

use Siren\Collaborators\Core\Interfaces\CollaboratorInvitationSender;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;
use Siren\Collaborators\Service\Services\CollaboratorInvitationTokens;
use Siren\Collaborators\Service\Services\InvitedCollaborators;
use Siren\Jobs\Core\Exceptions\RetryableJobException;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Interfaces\RetriesFailedJobs;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Core\Models\JobRetryPolicy;
use Siren\Jobs\Service\Services\JobService;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;

/**
 * Sends one invitation, once the organization may reach people.
 *
 * Until the merchant confirms their email, the job holds. It asks again
 * after a minute, then after waits that double up to an hour, for about
 * eight days, which outlasts the week a merchant has to confirm. Whatever
 * learns of the confirmation can send held invitations at once
 * ({@see \Siren\Collaborators\Service\Services\CollaboratorInvitations::releaseHeld()}).
 * A send the mail transport refuses is tried again the same way.
 *
 * The link is signed on the try that sends it, so a held invitation still
 * works for its full week. A send is written to the job's result as soon as
 * it goes, and a later run of the same job sends nothing.
 *
 * A job that names an invited record ({@see INVITED_ID}) sends only while
 * that record is still invited. One the merchant cancelled, or that was
 * accepted from an earlier email, is skipped, and the link it signs names
 * the record, so cancelling stops it working too.
 */
class SendCollaboratorInvitationJobExecutor implements JobExecutor, RetriesFailedJobs
{
    public const TYPE = 'collaborator_invitation';

    /** Why a held invitation has not gone yet. */
    public const HELD = 'Held until the organization confirms its email.';

    /** The payload key naming the invited record the invitation completes. */
    public const INVITED_ID = 'invitedId';

    /** Why an invitation was not sent: its invited record is gone or no longer invited. */
    public const CANCELLED = 'The invitation was cancelled or already accepted.';

    public function __construct(
        protected OrganizationOutreachGate $gate,
        protected CollaboratorInvitationSender $sender,
        protected CollaboratorInvitationTokens $tokens,
        protected JobService $jobs,
        protected InvitedCollaborators $invited
    ) {
    }

    public static function getType(): string
    {
        return self::TYPE;
    }

    /**
     * Whoever may see collaborators may follow their invitations.
     */
    public static function getAccessClass(): string
    {
        return Collaborator::class;
    }

    public function getRetryPolicy(): JobRetryPolicy
    {
        // About eight days: an hour apart once the waits reach an hour.
        return new JobRetryPolicy(200, 60, 3600);
    }

    public function execute(Job $job, JobContext $context): void
    {
        if (isset($job->getResult()['sentAt'])) {
            return;
        }

        $payload = $job->getPayload();
        $invitation = CollaboratorInvitation::fromArray(is_array($payload['invitation'] ?? null) ? $payload['invitation'] : []);

        if (!$this->gate->canReachPeople()) {
            throw new RetryableJobException(\esc_html(self::HELD));
        }

        $invitedId = isset($payload[self::INVITED_ID]) ? (int) $payload[self::INVITED_ID] : null;

        if ($invitedId !== null && $this->invited->findInvited($invitedId) === null) {
            $context->mergeResult(['skipped' => self::CANCELLED]);
            $this->jobs->saveResult($job, $context->getResult());

            return;
        }

        $outcome = $this->sender->send($invitation, $this->tokens->issue($invitation, $invitedId), hash('sha256', self::TYPE . ':' . $job->getJobId()));

        if ($outcome->hasFailed()) {
            throw new RetryableJobException(\esc_html((string) $outcome->getReason()));
        }

        $context->mergeResult($outcome->wasSent()
            ? ['sentAt' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM)]
            : ['skipped' => (string) $outcome->getReason()]);
        $this->jobs->saveResult($job, $context->getResult());
    }
}

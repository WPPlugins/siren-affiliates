<?php

namespace Siren\Collaborators\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Collaborators\Core\Events\CollaboratorInvitationQueued;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;
use Siren\Collaborators\Service\Executors\SendCollaboratorInvitationJobExecutor;
use Siren\Jobs\Core\Datastores\Job\Interfaces\JobDatastore;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;

/**
 * Queues invitations, one job each, and puts each invited person on the
 * collaborator list as invited ({@see InvitedCollaborators}), so the merchant
 * sees who they invited. The job names that record, so a cancelled
 * invitation is never sent and its link never works.
 *
 * Each queued invitation raises {@see CollaboratorInvitationQueued}, which
 * notes it in the activity of the programs it invites the person to.
 *
 * The route that takes invitations is refused until the merchant confirms
 * their email. The job checks the same gate before it sends
 * ({@see SendCollaboratorInvitationJobExecutor}), so an invitation queued any
 * other way waits for the confirmation too.
 */
class CollaboratorInvitations
{
    /** How long a live invitation stops a second one: the life of its link. */
    protected const RESEND_AFTER_DAYS = 7;

    /** The most held invitations one release sends on. Any more go on their own next try, within the hour. */
    protected const RELEASE_BATCH = CollaboratorInvitationAllowance::LIMIT;

    /** Where the organization's config records that it has sent invitations. */
    public const CONFIG_TYPE = 'collaboratorInvitations';
    public const CONFIG_SUBTYPE = 'org';
    public const FIRST_SENT_KEY = 'firstSentAt';

    public function __construct(
        protected JobService $jobs,
        protected TaskStrategy $tasks,
        protected OrganizationOutreachGate $gate,
        protected JobDatastore $jobRecords,
        protected ConfigDatastore $configs,
        protected InvitedCollaborators $invited,
        protected ?EventStrategy $events = null
    ) {
    }

    /**
     * Whether the organization has ever sent an invitation. One held until
     * the merchant confirms their email counts, since it goes once they do.
     *
     * Queuing records the first time in the organization's config, which
     * outlasts the jobs. An invitation queued before that record existed is
     * found by its job, while the job is kept. One that failed to send does
     * not count.
     *
     * @throws DatastoreErrorException
     */
    public function anySent(): bool
    {
        $recorded = $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::FIRST_SENT_KEY);

        if ($recorded !== null && $recorded !== '') {
            return true;
        }

        return $this->jobRecords->countAndWhere([
            ['column' => 'type', 'operator' => '=', 'value' => SendCollaboratorInvitationJobExecutor::TYPE],
            ['column' => 'status', 'operator' => 'IN', 'value' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING, Job::STATUS_COMPLETE]],
        ]) > 0;
    }

    /**
     * Which of the addresses already have a live invitation, so a merchant
     * never mails someone twice, whether they sent the second batch from the
     * wizard after a reload or from the Collaborators screen. An invitation
     * link works for 7 days, so after that the merchant can send a new one,
     * and one that failed to send doesn't count.
     *
     * Each job names its address by a hash, so this needs no payload.
     *
     * @param list<string> $emails
     * @return list<string> The addresses given that were invited, as given.
     * @throws DatastoreErrorException
     */
    public function alreadyInvited(array $emails): array
    {
        if ($emails === []) {
            return [];
        }

        $byHash = [];

        foreach ($emails as $email) {
            $byHash[self::addressKey($email)] = $email;
        }

        $since = (new DateTime())->modify('-' . self::RESEND_AFTER_DAYS . ' days')->format('Y-m-d H:i:s');
        $invited = [];

        /** @var list<Job> $jobs */
        $jobs = $this->jobRecords->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => SendCollaboratorInvitationJobExecutor::TYPE],
            ['column' => 'subtype', 'operator' => 'IN', 'value' => array_keys($byHash)],
            ['column' => 'status', 'operator' => 'IN', 'value' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING, Job::STATUS_COMPLETE]],
            ['column' => 'dateCreated', 'operator' => '>=', 'value' => $since],
        ]);

        foreach ($jobs as $job) {
            $invited[(string) $job->getSubtype()] = true;
        }

        return array_values(array_intersect_key($byHash, $invited));
    }

    /** What a job calls an address: a hash, the same however it is typed. */
    public static function addressKey(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    /**
     * @param list<CollaboratorInvitation> $invitations
     * @return int How many were queued.
     *
     * @throws DatastoreErrorException
     * @throws TaskDispatchFailedException
     */
    public function queue(array $invitations): int
    {
        $queued = 0;

        foreach ($invitations as $invitation) {
            $this->send($invitation, $this->invited->record($invitation));
            $queued++;
            $this->events?->broadcast(new CollaboratorInvitationQueued($invitation));
        }

        if ($queued > 0) {
            $this->recordFirstSent();
        }

        return $queued;
    }

    /**
     * Records that the organization has sent invitations, once. The
     * invitations are queued by now, so a failure here must not report the
     * send as failed. {@see anySent()} then finds the jobs instead.
     */
    protected function recordFirstSent(): void
    {
        try {
            if ($this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::FIRST_SENT_KEY) === null) {
                $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::FIRST_SENT_KEY, (string) time());
            }
        } catch (DatastoreErrorException $e) {
            // The jobs answer for the send until the next one records it.
        }
    }

    /**
     * Sends an invited person their invitation again, with a fresh link, as
     * the last one named it: the same programs, distributors and groups, the
     * same status on accepting and the merchant's same words. It counts
     * toward the day's allowance like any other invitation.
     *
     * The record holds what they join. How they join and the merchant's
     * words come from the last invitation's job while it is kept, and
     * otherwise fall back to joining as active, in Siren's words.
     *
     * @param list<int> $programIds
     * @param list<int> $distributorIds
     * @param list<int> $groupIds
     * @throws DatastoreErrorException
     * @throws TaskDispatchFailedException
     */
    public function resend(Collaborator $invited, array $programIds, array $distributorIds, array $groupIds): void
    {
        $last = $this->latestJob((string) $invited->getEmail());
        $before = $last === null ? [] : (array) ($last->getPayload()['invitation'] ?? []);

        $this->send(CollaboratorInvitation::fromArray([
            'email' => (string) $invited->getEmail(),
            'programIds' => $programIds,
            'distributorIds' => $distributorIds,
            'groupIds' => $groupIds,
            'statusOnAccept' => in_array($before['statusOnAccept'] ?? null, CollaboratorInvitation::statuses(), true)
                ? $before['statusOnAccept']
                : CollaboratorInvitation::ACTIVATE,
            'message' => $before['message'] ?? null,
        ]), $invited->getId());
    }

    /**
     * The newest invitation job for the address, or null when none is kept.
     *
     * @throws DatastoreErrorException
     */
    public function latestJob(string $email): ?Job
    {
        /** @var list<Job> $jobs */
        $jobs = $this->jobRecords->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => SendCollaboratorInvitationJobExecutor::TYPE],
            ['column' => 'subtype', 'operator' => '=', 'value' => self::addressKey($email)],
        ], 1, null, 'id', 'DESC');

        return $jobs[0] ?? null;
    }

    /**
     * Queues one invitation's job and starts it.
     *
     * @param int|null $invitedId The invited record the invitation completes, if it made one.
     * @throws DatastoreErrorException
     * @throws TaskDispatchFailedException
     */
    protected function send(CollaboratorInvitation $invitation, ?int $invitedId): void
    {
        $payload = ['invitation' => $invitation->toArray()];

        if ($invitedId !== null) {
            $payload[SendCollaboratorInvitationJobExecutor::INVITED_ID] = $invitedId;
        }

        $job = $this->jobs->enqueue(SendCollaboratorInvitationJobExecutor::TYPE, $payload, self::addressKey($invitation->email));
        $this->tasks->dispatch(new JobTask($job->getJobId()));
    }

    /**
     * Sends the organization's held invitations now, for whatever learns
     * that its email was confirmed. Without a call, each held invitation
     * still goes on its next try, within the hour.
     *
     * @return int How many invitations were sent on their way.
     * @throws DatastoreErrorException
     * @throws TaskDispatchFailedException
     */
    public function releaseHeld(): int
    {
        if (!$this->gate->canReachPeople()) {
            return 0;
        }

        $released = 0;

        foreach ($this->jobs->listRecent(SendCollaboratorInvitationJobExecutor::TYPE, [Job::STATUS_QUEUED], self::RELEASE_BATCH) as $job) {
            // A held invitation waits for its next try, which the task would
            // otherwise respect. Released on purpose, it runs now.
            $job = $this->jobs->releaseWait($job);
            $this->tasks->dispatch(new JobTask($job->getJobId()));
            $released++;
        }

        return $released;
    }
}

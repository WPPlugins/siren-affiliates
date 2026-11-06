<?php

namespace Siren\Collaborators\Service\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Executors\SendCollaboratorInvitationJobExecutor;
use Siren\Jobs\Core\Models\Job;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;

/**
 * Where an invited person's invitation stands, for the collaborator list.
 *
 * It reads the newest invitation job for the address:
 *
 *  - held: waiting for the merchant to confirm their own email address
 *  - sending: on its way
 *  - sent: delivered, with a link that works until `expiresAt`
 *  - expired: its link stopped working, 7 days after it was sent
 *  - failed: it could not be delivered
 *
 * A job is kept for a while after it finishes, so a record with no job left
 * has an invitation that expired long ago. One made in the last week with
 * no job never got one queued, and is shown as failed, so the merchant
 * sends it again.
 */
class InvitationStates
{
    public const HELD = 'held';
    public const SENDING = 'sending';
    public const SENT = 'sent';
    public const EXPIRED = 'expired';
    public const FAILED = 'failed';

    /** Whether the organization may reach people, read once for a whole list. */
    protected ?bool $canReachPeople = null;

    public function __construct(
        protected CollaboratorInvitations $invitations,
        protected OrganizationOutreachGate $gate
    ) {
    }

    /**
     * @return array{state: string, sentAt: string|null, expiresAt: string|null}|null Null for someone who is not invited.
     * @throws DatastoreErrorException
     */
    public function of(Collaborator $collaborator, ?int $now = null): ?array
    {
        if ($collaborator->getStatus() !== Collaborator::INVITED) {
            return null;
        }

        $now ??= time();
        $job = $this->invitations->latestJob((string) $collaborator->getEmail());

        if ($job === null) {
            $made = $collaborator->getCreatedDate()->getTimestamp();

            return self::state($now - $made > CollaboratorInvitationTokens::LIFETIME_SECONDS ? self::EXPIRED : self::FAILED);
        }

        $sentAt = $this->sentAt($job);

        if ($sentAt !== null) {
            $expiresAt = $sentAt->getTimestamp() + CollaboratorInvitationTokens::LIFETIME_SECONDS;

            return self::state(
                $expiresAt <= $now ? self::EXPIRED : self::SENT,
                $sentAt->format(DateTimeInterface::ATOM),
                (new DateTimeImmutable())->setTimestamp($expiresAt)->format(DateTimeInterface::ATOM)
            );
        }

        if ($job->getStatus() === Job::STATUS_FAILED || isset($job->getResult()['skipped'])) {
            return self::state(self::FAILED);
        }

        return self::state($this->canReachPeople() ? self::SENDING : self::HELD);
    }

    protected function sentAt(Job $job): ?DateTimeImmutable
    {
        $sentAt = $job->getResult()['sentAt'] ?? null;

        if (!is_string($sentAt)) {
            return null;
        }

        try {
            return new DateTimeImmutable($sentAt);
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function canReachPeople(): bool
    {
        return $this->canReachPeople ??= $this->gate->canReachPeople();
    }

    /**
     * @return array{state: string, sentAt: string|null, expiresAt: string|null}
     */
    protected static function state(string $state, ?string $sentAt = null, ?string $expiresAt = null): array
    {
        return ['state' => $state, 'sentAt' => $sentAt, 'expiresAt' => $expiresAt];
    }
}

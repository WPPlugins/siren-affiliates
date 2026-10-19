<?php

namespace Siren\Collaborators\Core\Models;

/**
 * What happened when Siren tried to invite one collaborator to set up an
 * account.
 *
 * The bulk "Send Signup Email" action used to report how many collaborator
 * records it loaded, which on the SaaS meant answering 200 "sent" with no
 * sender registered and no mail transport bound. Nothing was ever mailed. A
 * send now hands back one of these instead, so the count is a count of
 * deliveries and a failure has somewhere to be reported from.
 *
 * Skipped is neither a send nor a failure: the person may already have an
 * account, or the site may have registration closed. Nothing went out and
 * nothing is wrong.
 *
 * @see \Siren\Collaborators\Core\Interfaces\CollaboratorInviteSender
 */
final class InviteOutcome
{
    public const SENT = 'sent';
    public const SKIPPED = 'skipped';
    public const FAILED = 'failed';

    private function __construct(
        private readonly string $status,
        private readonly ?string $reason,
    ) {
    }

    public static function sent(): self
    {
        return new self(self::SENT, null);
    }

    public static function skipped(string $reason): self
    {
        return new self(self::SKIPPED, $reason);
    }

    public static function failed(string $reason): self
    {
        return new self(self::FAILED, $reason);
    }

    public function wasSent(): bool
    {
        return $this->status === self::SENT;
    }

    public function wasSkipped(): bool
    {
        return $this->status === self::SKIPPED;
    }

    public function hasFailed(): bool
    {
        return $this->status === self::FAILED;
    }

    /**
     * Why nothing was sent. Always set on a skip and on a failure.
     */
    public function getReason(): ?string
    {
        return $this->reason;
    }
}

<?php

namespace Siren\Collaborators\Core\Models;

/**
 * What came of asking to resend a collaborator's setup link.
 *
 * Not eligible means the address matched no active collaborator without an
 * account, or an account already uses it. Sent means the email is queued,
 * or went out when the worker reports it. Recently sent means one went to
 * the address a few minutes ago, or the address had its emails for the day,
 * so no other one goes. Failed means the address was eligible and the email
 * could not be queued or sent, such as while the org's mail is held.
 *
 * @see \Siren\Collaborators\Core\Interfaces\CollaboratorSetupLinkResender
 */
final class SetupLinkResend
{
    public const NOT_ELIGIBLE = 'not_eligible';
    public const SENT = 'sent';
    public const RECENTLY_SENT = 'recently_sent';
    public const FAILED = 'failed';

    private function __construct(
        private readonly string $status,
        private readonly ?int $collaboratorId,
    ) {
    }

    public static function notEligible(): self
    {
        return new self(self::NOT_ELIGIBLE, null);
    }

    public static function sent(int $collaboratorId): self
    {
        return new self(self::SENT, $collaboratorId);
    }

    public static function recentlySent(int $collaboratorId): self
    {
        return new self(self::RECENTLY_SENT, $collaboratorId);
    }

    public static function failed(int $collaboratorId): self
    {
        return new self(self::FAILED, $collaboratorId);
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Whether the address belongs to an active collaborator with no account.
     */
    public function isEligible(): bool
    {
        return $this->status !== self::NOT_ELIGIBLE;
    }

    /**
     * Whether a setup email went out now or a few minutes ago.
     */
    public function emailOnItsWay(): bool
    {
        return $this->status === self::SENT || $this->status === self::RECENTLY_SENT;
    }

    /**
     * The collaborator the link is for: the one in the org the caller named,
     * or the first one found. Null when not eligible.
     */
    public function getCollaboratorId(): ?int
    {
        return $this->collaboratorId;
    }
}

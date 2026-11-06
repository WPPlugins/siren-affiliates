<?php

namespace Siren\Collaborators\Service\Services;

/**
 * How many invitations an organization may send now, and the words that
 * tell the merchant when a send would pass it. With no daily limit, that is
 * a whole request's worth.
 */
final class InvitationAllowanceCheck
{
    /**
     * @param int $limit The most people one request names.
     * @param int $remaining How many more it may send now.
     */
    public function __construct(
        public readonly int $limit,
        public readonly int $remaining
    ) {
    }

    /**
     * Why a send past the limit is refused.
     */
    public function refusal(): string
    {
        return sprintf('You can invite up to %d people at a time. For more people at once, import a list.', $this->limit);
    }

    /**
     * The same, for the app.
     *
     * @return array{type: string, limit: int, remaining: int}
     */
    public function context(): array
    {
        return [
            'type' => 'invitation_limit',
            'limit' => $this->limit,
            'remaining' => $this->remaining,
        ];
    }
}

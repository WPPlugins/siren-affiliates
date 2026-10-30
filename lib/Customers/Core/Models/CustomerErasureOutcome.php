<?php

namespace Siren\Customers\Core\Models;

/**
 * What one source did with an erasure request: how many records it removed
 * or cleared, how many it kept and why, and the collaborators who lost a
 * link to the shopper.
 *
 * Counts and reasons only. A message never names the shopper or quotes an
 * identifier, because it is shown, returned and sometimes logged.
 */
final class CustomerErasureOutcome
{
    /**
     * @param int $removed Records removed, or cleared of the shopper.
     * @param int $retained Records kept, such as sales the merchant's accounting needs.
     * @param list<string> $messages Why records were kept, or what failed.
     * @param list<int> $unlinkedCollaboratorIds Collaborators who were linked to the shopper and no longer are.
     * @param bool $failed Whether the source could not finish.
     */
    public function __construct(
        private int $removed = 0,
        private int $retained = 0,
        private array $messages = [],
        private array $unlinkedCollaboratorIds = [],
        private bool $failed = false
    ) {
    }

    public static function nothing(): self
    {
        return new self();
    }

    public static function failure(string $message): self
    {
        return new self(0, 0, [$message], [], true);
    }

    public function getRemoved(): int
    {
        return $this->removed;
    }

    public function getRetained(): int
    {
        return $this->retained;
    }

    /**
     * @return list<string>
     */
    public function getMessages(): array
    {
        return $this->messages;
    }

    /**
     * @return list<int>
     */
    public function getUnlinkedCollaboratorIds(): array
    {
        return $this->unlinkedCollaboratorIds;
    }

    public function hasFailed(): bool
    {
        return $this->failed;
    }
}

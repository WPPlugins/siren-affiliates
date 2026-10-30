<?php

namespace Siren\Customers\Core\Models;

/**
 * What one erasure request did across every source.
 *
 * @see \Siren\Customers\Core\Interfaces\CustomerDataRequests::erase()
 */
final class CustomerErasureReport
{
    /**
     * @param bool $found Whether Siren held anything for the shopper.
     * @param int $removed Records removed or cleared.
     * @param int $retained Records kept.
     * @param list<string> $messages Why records were kept, or what failed. Never names the shopper.
     * @param list<int> $unlinkedCollaboratorIds Collaborators who lost a link to the shopper.
     * @param bool $complete Whether every source finished. A request that didn't can be sent again.
     */
    public function __construct(
        private bool $found,
        private int $removed,
        private int $retained,
        private array $messages,
        private array $unlinkedCollaboratorIds,
        private bool $complete
    ) {
    }

    public static function nothingFound(): self
    {
        return new self(false, 0, 0, [], [], true);
    }

    /**
     * @param list<CustomerErasureOutcome> $outcomes
     */
    public static function fromOutcomes(array $outcomes): self
    {
        $removed = 0;
        $retained = 0;
        $messages = [];
        $collaborators = [];
        $complete = true;

        foreach ($outcomes as $outcome) {
            $removed += $outcome->getRemoved();
            $retained += $outcome->getRetained();
            $messages = array_merge($messages, $outcome->getMessages());
            $collaborators = array_merge($collaborators, $outcome->getUnlinkedCollaboratorIds());
            $complete = $complete && !$outcome->hasFailed();
        }

        return new self(
            true,
            $removed,
            $retained,
            array_values(array_unique($messages)),
            array_values(array_unique($collaborators)),
            $complete
        );
    }

    public function wasFound(): bool
    {
        return $this->found;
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

    public function isComplete(): bool
    {
        return $this->complete;
    }

    /**
     * @return array{found: bool, removed: int, retained: int, messages: list<string>, unlinkedCollaborators: int, complete: bool}
     */
    public function toArray(): array
    {
        return [
            'found' => $this->found,
            'removed' => $this->removed,
            'retained' => $this->retained,
            'messages' => $this->messages,
            // A count, not ids. Who referred whom stays with the merchant's records.
            'unlinkedCollaborators' => count($this->unlinkedCollaboratorIds),
            'complete' => $this->complete,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $messages = array_values(array_filter(
            is_array($data['messages'] ?? null) ? $data['messages'] : [],
            'is_string'
        ));

        return new self(
            (bool) ($data['found'] ?? false),
            (int) ($data['removed'] ?? 0),
            (int) ($data['retained'] ?? 0),
            $messages,
            [],
            (bool) ($data['complete'] ?? false)
        );
    }
}

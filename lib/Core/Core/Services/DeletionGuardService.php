<?php

namespace Siren\Core\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Core\Core\Events\DeletionBlockersRequested;
use Siren\Core\Core\Models\DeletionBlocker;
use Siren\Core\Core\Exceptions\DeletionBlockedException;

/**
 * Decides whether a record may be permanently deleted.
 *
 * A permanent delete used to remove the row and leave everything that pointed
 * at it behind. A collaborator who was owed money could be deleted, and their
 * obligations and payouts stayed with nobody to pay. This service is the one
 * place that asks "is anything still attached?" before the row goes.
 *
 * It asks by broadcasting {@see DeletionBlockersRequested}. The domains that
 * own the dependents (payouts, obligations, credit balances) answer, so the
 * record's own domain never has to know about them.
 */
class DeletionGuardService
{
    protected EventStrategy $events;

    public function __construct(EventStrategy $events)
    {
        $this->events = $events;
    }

    /**
     * Collects everything that stands in the way of deleting the record.
     *
     * @param class-string $recordType
     * @return DeletionBlocker[] Empty when the record may be deleted.
     */
    public function getBlockers(string $recordType, int|string $recordId): array
    {
        $event = new DeletionBlockersRequested($recordType, $recordId);
        $this->events->broadcast($event);

        return $event->getBlockers();
    }

    /**
     * Throws when the record still has something attached.
     *
     * @param class-string $recordType
     * @param string $noun What to call the record in the message, for example "collaborator".
     * @throws DeletionBlockedException
     */
    public function assertDeletable(string $recordType, int|string $recordId, string $noun): void
    {
        $blockers = $this->getBlockers($recordType, $recordId);

        if ($blockers === []) {
            return;
        }

        throw new DeletionBlockedException(\esc_html($this->describe($noun, $blockers)), $blockers); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
    }

    /**
     * Builds the sentence a person reads when a delete is refused.
     *
     * @param DeletionBlocker[] $blockers
     */
    public function describe(string $noun, array $blockers): string
    {
        return sprintf(
            'This %s cannot be permanently deleted because it still has %s. Settle or cancel them first.',
            $noun,
            $this->joinPhrases(array_map(fn(DeletionBlocker $blocker) => $blocker->describe(), $blockers))
        );
    }

    /**
     * Joins phrases as "a", "a and b", or "a, b and c".
     *
     * @param string[] $phrases
     */
    public function joinPhrases(array $phrases): string
    {
        $phrases = array_values($phrases);
        $last = array_pop($phrases);

        if ($phrases === []) {
            return (string) $last;
        }

        return implode(', ', $phrases) . ' and ' . $last;
    }
}

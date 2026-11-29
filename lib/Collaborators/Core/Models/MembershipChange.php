<?php

namespace Siren\Collaborators\Core\Models;

use Siren\Collaborators\Core\Enums\MembershipOutcome;

/**
 * What one ledger call did at one place, collaborator by collaborator, and
 * the token that names the call.
 *
 * The ledger draws the token for each call. The leave announced from a
 * change carries it in its identity, so two calls never announce under one
 * key. {@see \Siren\Collaborators\Core\Services\MembershipLedger::release()}
 * is the one exception: its token is "hold:{holdId}", the same on every
 * attempt at one hold's ending, so a retried ending announces under the
 * key the first attempt used.
 *
 * An add with an end also reports the collaborators whose time limit it
 * started again ({@see self::renewed()}). Their outcome stays AlreadyThere,
 * since no row was written.
 *
 * An add also reports the collaborators it found there for another reason
 * and now holds there too ({@see self::alsoHeld()}), so a caller can tell an
 * add that changed nothing from one that opened a hold of its cause on a
 * membership the person already had. Their outcome stays AlreadyThere.
 */
final class MembershipChange
{
    /**
     * @param array<int, MembershipOutcome> $outcomes Collaborator id => what the call did for them, every collaborator given, in the order given.
     * @param string $token 32 hex characters, fresh for each ledger call, or "hold:{holdId}" from release().
     * @param list<int> $renewed The collaborators whose hold of the add's cause this call ended and opened again with the new end.
     * @param list<int> $alsoHeld The collaborators already there whose first open hold of the add's cause this call opened.
     * @param list<int> $whileEnding The collaborators already there whose only hold was an ending in flight.
     */
    public function __construct(
        public readonly MembershipPlace $place,
        public readonly array $outcomes,
        public readonly string $token,
        public readonly array $renewed = [],
        public readonly array $alsoHeld = [],
        public readonly array $whileEnding = []
    ) {
    }

    /**
     * The collaborators this add found already there, with no open hold of
     * its cause, and gave one: the cause is now another reason they stay.
     * Empty for every call but an add.
     *
     * @return list<int>
     */
    public function alsoHeld(): array
    {
        return $this->alsoHeld;
    }

    /**
     * The collaborators this add found already there with nothing holding
     * them but an ending in flight: a time limit run had ended their hold
     * and not yet finished it (slice 26). The add's hold may keep them, as
     * on WordPress, or the run may still take them out, as it can on Siren
     * Cloud, so the caller says which happened only by checking. Never in
     * alsoHeld(). Empty for every call but an add.
     *
     * @return list<int>
     */
    public function whileEnding(): array
    {
        return $this->whileEnding;
    }

    /**
     * The collaborators whose time limit this add started again: they were
     * there, held by this cause with an end, and now hold it until the new
     * end. Empty for every call but an add with an end.
     *
     * @return list<int>
     */
    public function renewed(): array
    {
        return $this->renewed;
    }

    /**
     * The collaborators whose rows this call's own inserts wrote.
     *
     * @return list<int>
     */
    public function added(): array
    {
        return $this->with(MembershipOutcome::Added);
    }

    /**
     * The collaborators whose rows this call's own delete removed.
     *
     * @return list<int>
     */
    public function removed(): array
    {
        return $this->with(MembershipOutcome::Removed);
    }

    public function outcomeOf(int $collaboratorId): ?MembershipOutcome
    {
        return $this->outcomes[$collaboratorId] ?? null;
    }

    /**
     * @return list<int>
     */
    private function with(MembershipOutcome $outcome): array
    {
        return array_keys(array_filter($this->outcomes, static fn(MembershipOutcome $each): bool => $each === $outcome));
    }
}

<?php

namespace Siren\WordPress\Core\Interfaces;

/**
 * Whether a collaborator's WordPress account may hold the collaborator role,
 * which opens the collaborator dashboard and makes the account a Siren user,
 * whose browser earns no one a reward.
 *
 * {@see \Siren\WordPress\Core\Listeners\SetCollaboratorRole} asks this before
 * it adds the role to an account mapped to a collaborator.
 *
 * Bindings:
 * - {@see \Siren\WordPress\Core\Services\EveryCollaboratorHoldsRole}, every
 *   edition: every mapped collaborator holds it, as before the buyer path.
 * - `Siren\WordPress\Integration\Buyers\Services\PaidCollaboratorRolePolicy`,
 *   on Plus and Pro: only a person a program pays money, or who applied for
 *   one (docs/architecture/enrollers-buyers.md, rule 6).
 */
interface CollaboratorRolePolicy
{
    /**
     * True or false, or null when the answer could not be read. A false is
     * kept on the account until the person starts earning money, and a null
     * is asked again at the next permission check.
     */
    public function mayHoldRole(int $collaboratorId): ?bool;
}

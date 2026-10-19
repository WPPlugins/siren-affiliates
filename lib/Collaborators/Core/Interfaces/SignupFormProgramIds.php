<?php

namespace Siren\Collaborators\Core\Interfaces;

/**
 * The programs a registration form's signed token signs people up to.
 *
 * The token names programs by id. A platform whose ids changed after the
 * token was issued, such as a WordPress site that moved to Siren Cloud,
 * answers the ids the programs have now.
 */
interface SignupFormProgramIds
{
    /**
     * @param array<string, mixed> $claims The token's verified claims.
     * @return mixed The program ids, for the route's own validation.
     */
    public function programIds(array $claims): mixed;
}

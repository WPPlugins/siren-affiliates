<?php

namespace Siren\Collaborators\Core\Interfaces;

/**
 * The programs, distributors and collaborator groups a registration form's
 * signed token signs people up to.
 *
 * The token names them by id. A platform whose ids changed after the token
 * was issued, such as a WordPress site that moved to Siren Cloud, answers
 * the ids the records have now.
 */
interface SignupFormProgramIds
{
    /**
     * @param array<string, mixed> $claims The token's verified claims.
     * @return mixed The program ids, for the route's own validation.
     */
    public function programIds(array $claims): mixed;

    /**
     * @param array<string, mixed> $claims The token's verified claims.
     * @return mixed The distributor ids, for the route's own validation.
     */
    public function distributorIds(array $claims): mixed;

    /**
     * @param array<string, mixed> $claims The token's verified claims.
     * @return mixed The collaborator group ids, for the route's own validation.
     */
    public function groupIds(array $claims): mixed;
}

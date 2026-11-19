<?php

namespace Siren\Collaborators\Core\Models;

/**
 * Access marker for collaborator applications and the forms they come
 * through.
 *
 * Reading it shows the applications waiting for review, each applicant's
 * answers, the application forms and their activity. Creating, updating and
 * deleting it build and change the forms, and update also approves and
 * declines an applicant. It is its own target so a role can review
 * applications without changing programs, and read them without deciding
 * them, which a check on {@see \Siren\Programs\Core\Models\Program} or an
 * admin-only gate could not tell apart.
 *
 * @see \Siren\Roles\Grants\RoleGrants
 */
final class CollaboratorApplications
{
}

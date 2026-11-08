<?php

namespace Siren\Notes\Core\Models;

/**
 * Authorization target for deleting a handwritten note someone else wrote. A
 * zero-shape marker class the auth policy evaluator matches roles against.
 *
 * `ActionTypes::Delete` on it lets a member delete any member's handwritten
 * note. The author deletes their own note without it. Only admins hold it:
 * WordPress grants it to administrators
 * ({@see \Siren\WordPress\Integration\Listeners\SetUserPermissions}), and
 * Siren Cloud to org admins, who may do everything
 * ({@see \Siren\SaaS\Auth\AuthUser::canDoAction}). A platform manager holds
 * neither.
 *
 * @see \Siren\Notes\Service\Services\HandwrittenNoteAccess
 */
final class AnyHandwrittenNote
{
}

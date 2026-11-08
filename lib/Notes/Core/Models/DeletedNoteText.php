<?php

namespace Siren\Notes\Core\Models;

/**
 * Authorization target for reading what a deleted handwritten note said. A
 * zero-shape marker class the auth policy evaluator matches roles against.
 *
 * `ActionTypes::Read` on it lets a member read a deleted note's text and history
 * from the line the deletion left in the activity. Admins and platform managers
 * hold it, on WordPress and on Siren Cloud alike
 * ({@see \Siren\Roles\Grants\PlatformManagerGrant}). Everyone else sees only the
 * line.
 *
 * @see \Siren\Notes\Service\Services\HandwrittenNoteAccess::mayReadDeleted()
 */
final class DeletedNoteText
{
}

<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Programs\Core\Exceptions\CollaboratorGroupBusyException;

/**
 * Runs one change of a collaborator group, or one program save that leaves a
 * program bound to it, alone.
 *
 * A program's readiness reads the structure of the group it binds
 * (CascadeGroupReadinessCheck), and the group routes read which programs that
 * went live pay a cascade through the group (CascadeGroupDependents). Each
 * check could pass on the other's old state: a draft going live on a group
 * while the group switches to flat would end up live over a flat group, and
 * so would a live program edited to bind the group at that moment. Holding
 * the group for the whole of either write keeps the second from reading
 * until the first is saved.
 *
 * Who holds it, always outside any unit of work, with the unit inside the
 * work:
 *
 * - UpdateCollaboratorGroup and DeleteCollaboratorGroup, for the group they
 *   change.
 * - CreateNewProgram, UpdateProgram and ProgramBulkAction (`activate` and
 *   `deactivate`, per program), for the group ProgramBoundGroup names for the
 *   save. They take it after the program's ProgramSaveLock, never before.
 *
 * Lock order: a request takes program locks first, in ascending id order, and
 * a group lock last. The group routes take only the group lock and never a
 * program lock. So no two requests can each hold a lock the other waits for.
 *
 * It is the same lock table and the same pattern as ProgramSaveLock: a row
 * keyed by the group id, re-entrant within a request, released in a
 * `finally`.
 *
 * @see ProgramSaveLock
 */
interface CollaboratorGroupSaveLock
{
    /**
     * Runs the work while holding the group. A caller that already holds it in
     * this request runs at once.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws CollaboratorGroupBusyException When another request holds the group for longer than this one waits.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When the lock row can't be read or written. Nothing of the work runs. Every route that takes the group lock logs it with the group id and answers 500 with context `['type' => 'GROUP_LOCK_UNREADABLE']`.
     */
    public function run(int $groupId, callable $work): mixed;
}

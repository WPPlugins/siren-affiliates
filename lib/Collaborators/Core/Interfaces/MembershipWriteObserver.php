<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;

/**
 * Hears every membership row the ledger writes or deletes, once per ledger
 * call, so a module that keeps something derived from memberships, such as
 * whether a person is in any program that pays money, keeps it in one place
 * whatever path made the change.
 *
 * {@see \Siren\Collaborators\Core\Services\MembershipLedger} calls before()
 * once per add() or remove(), before it writes, and keeps what it answers.
 * It calls after() once per call, with that token, only when the call
 * changed a row: on an add the collaborators the kind answered as added, on
 * a removal those it truly removed. A call that changed nothing never calls
 * after(). Inside a unit of work after() runs once the unit has committed,
 * through {@see \Siren\Core\Interfaces\UnitOfWork::afterCommit()}, so a
 * write that is rolled back reaches no observer. With no unit running it
 * runs straight after the write.
 *
 * An observer never fails a write. The ledger logs a throw from either
 * method at error, naming the observer's class, and the write, its history,
 * the path's announcements and the other observers go on.
 *
 * Observers are listed by {@see MembershipWriteObservers}. The interface
 * names nothing outside the Collaborators core, so every edition can run
 * the ledger with none.
 */
interface MembershipWriteObserver
{
    /**
     * Called before the ledger writes. Read here whatever after() needs to
     * compare against: the ledger has not changed anything yet.
     *
     * @param list<int> $collaboratorIds The collaborators the ledger call was given, each once.
     * @return mixed Anything. The ledger hands it back to after() unchanged.
     */
    public function before(array $collaboratorIds, MembershipPlace $place): mixed;

    /**
     * Called after the write, with the collaborators whose row really
     * changed. Never called with an empty list.
     *
     * @param mixed $token What before() answered for this call.
     * @param list<int> $changedIds Added on an add, removed on a removal.
     */
    public function after(mixed $token, array $changedIds, MembershipPlace $place, MembershipCause $cause): void;
}

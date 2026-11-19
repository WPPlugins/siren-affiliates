<?php

namespace Siren\Core\Interfaces;

/**
 * Marks a REST controller whose writes must all be saved or all be undone.
 *
 * The platform's REST strategy runs a marked controller, and the interceptors
 * that follow it, inside one {@see UnitOfWork}. The interceptors are included
 * because much of a create or update happens there: a collaborator's tracking
 * code and program bindings, and a program's configuration rows, are written
 * by listeners of the action event an interceptor broadcasts.
 *
 * The writes are saved only when the response is a success. A response of 400
 * or above undoes them, so an error always means nothing was written.
 *
 * Do not mark a controller that must keep a row when it answers with an
 * error, such as a failed sign-in that records the attempt.
 *
 * Do not mark a controller that holds a lock from the shared lock table
 * through its save, such as UpdateProgram. The lock row must be written
 * outside any transaction, and released after it ends, so such a controller
 * runs its own unit inside the lock, broadcasts its action event inside that
 * unit, and keeps only response shaping for its interceptors.
 */
interface RunsInUnitOfWork
{
}

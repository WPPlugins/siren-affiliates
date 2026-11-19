<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Moves a program's status only while it still holds the status the caller
 * read. ProgramStatusWriter uses it, so a save that ProgramStatusGuard
 * checked against one status can't land on a program whose status has moved
 * since.
 *
 * The program database handler implements it with one UPDATE through
 * {@see \Siren\Core\Interfaces\SetIfEqualsStrategy}, picked by id inside the
 * current tenant, and drops its cached row afterwards, as
 * CouponUseDatabaseDatastoreHandler does for OpenCouponUseClaim.
 */
interface ProgramStatusSwap
{
    /**
     * @return bool Whether the program held `$from` and now holds `$to`. False when its status
     *              moved or the program is gone. True also when `$to` equals `$from`.
     * @throws DatastoreErrorException
     */
    public function swapStatus(int $programId, string $from, string $to): bool;

    /**
     * Drops the program's cached row in every shape the handler caches it,
     * as swapStatus() does after its write, so the next find() of it in this
     * request reads the database. ProgramSaveService calls it, through
     * ProgramStatusWriter::forgetCachedRow(), before it reads a status again
     * inside the locks, so a status another process wrote is seen.
     */
    public function forgetCachedRow(int $programId): void;
}

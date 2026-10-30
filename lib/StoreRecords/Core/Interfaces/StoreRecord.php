<?php

namespace Siren\StoreRecords\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;

/**
 * Siren's own record of something stores also own, such as a coupon, a
 * product or a customer. Every kind's record model implements this, so the
 * parts every kind shares can merge and split any of them.
 */
interface StoreRecord extends DataModel, HasSingleIntIdentity
{
    /**
     * The record this one was merged into, or null. A merged record never
     * matches anything, and old links to it resolve to the survivor.
     */
    public function getMergedIntoId(): ?int;
}

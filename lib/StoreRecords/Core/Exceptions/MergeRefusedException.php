<?php

namespace Siren\StoreRecords\Core\Exceptions;

use RuntimeException;

/**
 * A merge or split that can't run as asked, such as a record merged into
 * itself, a record that was already merged, or a store credit coupon. The
 * message says why, in words a merchant can read.
 */
class MergeRefusedException extends RuntimeException
{
}

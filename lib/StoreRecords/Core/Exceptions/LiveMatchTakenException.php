<?php

namespace Siren\StoreRecords\Core\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;

/**
 * Another live identity at the same store already holds one of the values
 * a write claims, such as the same coupon code at the same WooCommerce store.
 *
 * It is a {@see DuplicateEntryException}, so a caller that already handles a
 * duplicate row handles this too.
 */
class LiveMatchTakenException extends DuplicateEntryException
{
}

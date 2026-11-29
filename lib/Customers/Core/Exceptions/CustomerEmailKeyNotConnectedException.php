<?php

namespace Siren\Customers\Core\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * The site has no Siren Cloud connection to ask for the customer email key.
 *
 * A connector that is installed and not yet connected is in its normal first
 * state, so this is not a fault to log. It is a kind of
 * {@see DatastoreErrorException}, so a caller that only needs to know the key
 * is missing catches it as one.
 */
class CustomerEmailKeyNotConnectedException extends DatastoreErrorException
{
}

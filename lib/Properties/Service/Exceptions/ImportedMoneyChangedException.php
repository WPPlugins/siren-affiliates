<?php

namespace Siren\Properties\Service\Exceptions;

use Exception;

/**
 * The store's imported money is no longer what the org admin reviewed, or
 * the store's migration is running right now. Nothing was approved. Maps to
 * a 409, and the admin reviews again.
 */
class ImportedMoneyChangedException extends Exception
{
}

<?php

namespace Siren\Programs\Core\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A recipe named a sale rule for a program or a distributor, and the rule
 * could not be saved.
 *
 * The record is not created, since without the rule it would take the
 * rule's default, and a points program would leave its members' own
 * purchases out. Its message says so in a manager's words.
 */
class SaleRulesNotSaved extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct("Its sale rules couldn't be saved, so it wasn't created. Import the recipe again to add it.", 0, $previous);
    }
}

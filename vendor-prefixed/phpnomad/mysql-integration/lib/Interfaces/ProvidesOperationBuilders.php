<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\MySql\Integration\Interfaces;

use Siren\Vendor\PHPNomad\Database\Interfaces\ClauseBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;

/** @internal Builder access for the exact active coordinated query handle. */
interface ProvidesOperationBuilders
{
    /** @return array{QueryBuilder, ClauseBuilder} */
    public function createOperationBuilders(QueryStrategy $queryStrategy): array;
}

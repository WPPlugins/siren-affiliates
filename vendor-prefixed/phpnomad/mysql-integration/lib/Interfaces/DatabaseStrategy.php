<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\MySql\Integration\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

interface DatabaseStrategy
{
    /**
     * Parses the args, making them safe for execution.
     *
     * @param string $query
     * @param ...$args
     * @return string
     */
    public function parse(string $query, ...$args): string;

    /**
     * Queries the database. Note that this does not sanitize. Use QueryStrategy::parse to sanitize.
     *
     * @param string $query
     * @return mixed
     * @throws DatastoreErrorException
     */
    public function query(string $query);
}

<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\SafeMySql\Integration\Strategies;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy;

/** The callback-only view of a coordinated connection. */
final class SafeMySqlOperationDatabaseStrategy implements DatabaseStrategy
{
    private bool $active = true;

    public function __construct(private SafeMySqlCoordinatedDatabaseStrategy $owner)
    {
    }

    public function close(): void
    {
        $this->active = false;
    }

    public function parse(string $query, ...$args): string
    {
        return $this->owner->parse($query, ...$args);
    }

    public function query(string $query)
    {
        if (!$this->active) {
            throw new DatastoreErrorException('The coordinated operation backend is no longer active.');
        }

        return $this->owner->query($query);
    }
}

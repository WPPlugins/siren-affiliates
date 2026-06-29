<?php

namespace Siren\Utilities\Core\Events;

use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Mutable event broadcast by the tables status contributor so each domain
 * can add its own expected-tables to the check list. Keeps the WordPress
 * Integration contributor free of cross-domain imports: no hand-curated
 * list of every Siren table, no drift when a new domain ships.
 *
 * Listeners call {@see addTable} with a fully-resolved Table instance from
 * the container.
 */
final class ExpectedTablesRequested implements Event
{
    /** @var list<Table> */
    protected array $tables = [];

    public function addTable(Table $table): void
    {
        $this->tables[] = $table;
    }

    /**
     * @return list<Table>
     */
    public function getTables(): array
    {
        return $this->tables;
    }

    public static function getId(): string
    {
        return 'expected_tables_requested';
    }
}

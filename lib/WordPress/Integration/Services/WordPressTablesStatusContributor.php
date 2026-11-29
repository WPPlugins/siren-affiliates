<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableExistsStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Utilities\Core\Interfaces\StatusContributor;
use Siren\WordPress\Core\Support\ThrownMessage;

/**
 * Status contributor reporting every expected Siren table. Installed rows
 * show their count; missing rows emit a 'error' status plus a repairId
 * the UI's repair framework can dispatch against.
 *
 * The expected-tables list is built per-request by broadcasting the
 * {@see ExpectedTablesRequested} event. Each domain's Initializer listens and adds
 * its own tables, so this contributor never needs to import or know about
 * domain packages directly.
 *
 * @see \Siren\Utilities\Core\Interfaces\StatusContributor
 */
class WordPressTablesStatusContributor implements StatusContributor
{
    public function __construct(
        protected EventStrategy $events,
        protected TableExistsStrategy $tableExists,
        protected QueryStrategy $queryStrategy,
    ) {
    }

    public function getKey(): string
    {
        return 'tables';
    }

    public function getLabel(): string
    {
        return 'Database tables';
    }

    /**
     * @return list<array{label: string, value: string, status: string, detail?: string, repairId?: string}>
     */
    public function getRows(): array
    {
        $event = new ExpectedTablesRequested();
        $this->events->broadcast($event);

        $rows = [];
        foreach ($event->getTables() as $table) {
            try {
                $name = $table->getName();
                if ($this->tableExists->exists($name)) {
                    // Scope rule waived deliberately: this diagnostics contributor
                    // counts rows across arbitrary plugin tables, which have no
                    // single owning Datastore to host the query.
                    /** @phpstan-ignore phpnomad.database.scope */
                    $count = $this->queryStrategy->estimatedCount($table);
                    $rows[] = [
                        'label' => $name,
                        'value' => number_format($count) . ' rows',
                        'status' => 'ok',
                    ];
                } else {
                    $rows[] = [
                        'label' => $name,
                        'value' => 'Missing',
                        'status' => 'error',
                        'repairId' => 'install-missing-tables',
                        'detail' => 'Run plugin activation or the repair action to create this table.',
                    ];
                }
            } catch (\Throwable $e) {
                $rows[] = [
                    'label' => get_class($table),
                    'value' => 'Unavailable: ' . ThrownMessage::text($e),
                    'status' => 'warn',
                ];
            }
        }
        return $rows;
    }
}

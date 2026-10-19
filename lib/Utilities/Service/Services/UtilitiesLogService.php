<?php

namespace Siren\Utilities\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Utilities\Core\Services\LogContextRenderer;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Utilities\Core\Adapters\LogLevelAdapter;
use Siren\Utilities\Core\Datastores\LogEntry\Interfaces\LogEntryDatastore;
use Siren\Utilities\Core\Models\LogEntry;

/**
 * Read/write operations on the Siren log table.
 *
 * Writes are narrow: one method takes a severity + message + context and
 * records a row. Reads are broader. List, filter by level, filter by
 * message text, and filter by timestamp cutoff all share one query path so
 * the UI's search and filter controls stay consistent.
 */
class UtilitiesLogService
{
    public const DEFAULT_LIMIT = 200;
    public const MAX_LIMIT = 1000;

    public function __construct(
        protected LogEntryDatastore $entries,
        protected LogLevelAdapter $levels,
        protected LoggerStrategy $logger,
    ) {
    }

    /**
     * Persist a single ItemLogged-style event.
     *
     * @param array<mixed> $context
     * @throws DatastoreErrorException
     */
    public function record(int $severity, string $message, array $context = []): void
    {
        // An exception object encodes to an empty JSON value, so the row used
        // to hold {"exception":[]} and nothing about what failed. The
        // renderer turns it into its class, message, location and trace, and
        // names the entry when the caller logged the exception with no label.
        $renderer = new LogContextRenderer();

        $this->entries->create([
            'severity' => $severity,
            'message' => $renderer->headline($message, $context),
            'context' => json_encode(
                $renderer->render($context),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
            ) ?: '{}',
        ]);
    }

    /**
     * Fetch entries newest-first with optional filters.
     *
     * @return list<LogEntry>
     * @throws DatastoreErrorException
     */
    public function list(
        ?string $level = null,
        ?string $search = null,
        ?string $sinceIso = null,
        int $limit = self::DEFAULT_LIMIT,
        int $offset = 0,
    ): array {
        $conditions = $this->buildConditions($level, $search, $sinceIso);
        $bounded = max(1, min(self::MAX_LIMIT, $limit));
        $offset = max(0, $offset);

        /** @var list<LogEntry> $results */
        $results = $this->entries->andWhere(
            $conditions,
            $bounded,
            $offset > 0 ? $offset : null,
            'id',
            'DESC'
        );
        return $results;
    }

    /**
     * Count rows matching the same filters (for pagination).
     *
     * @throws DatastoreErrorException
     */
    public function count(
        ?string $level = null,
        ?string $search = null,
        ?string $sinceIso = null,
    ): int {
        return $this->entries->countAndWhere($this->buildConditions($level, $search, $sinceIso));
    }

    /**
     * @return list<array{column: string, operator: string, value: mixed}>
     */
    protected function buildConditions(
        ?string $level,
        ?string $search,
        ?string $sinceIso,
    ): array {
        $conditions = [];

        if ($level !== null && $level !== '') {
            $severity = $this->levels->levelToSeverity($level);
            if ($severity !== null) {
                $conditions[] = [
                    'column' => 'severity',
                    'operator' => '=',
                    'value' => $severity,
                ];
            }
        }

        if ($search !== null && trim($search) !== '') {
            $conditions[] = [
                'column' => 'message',
                'operator' => 'LIKE',
                'value' => '%' . trim($search) . '%',
            ];
        }

        if ($sinceIso !== null && $sinceIso !== '') {
            try {
                $since = new \DateTimeImmutable($sinceIso);
                $conditions[] = [
                    'column' => 'dateCreated',
                    'operator' => '>=',
                    'value' => $since->format('Y-m-d H:i:s'),
                ];
            } catch (\Exception $e) {
                // Log the bad value so whoever emits it can be found. We'd
                // rather show all rows than crash, so the filter is skipped.
                $this->logger->notice(
                    'Invalid `since` filter on /utilities/logs, skipping.',
                    ['value' => $sinceIso, 'error' => $e->getMessage()]
                );
            }
        }

        return $conditions;
    }

}

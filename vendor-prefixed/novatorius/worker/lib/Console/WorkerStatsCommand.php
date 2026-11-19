<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker\Console;

use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces\TaskRecordDatastore;
use Siren\Vendor\PHPNomad\Console\Interfaces\Command;
use Siren\Vendor\PHPNomad\Console\Interfaces\Input;
use Siren\Vendor\PHPNomad\Console\Interfaces\OutputStrategy;

/**
 * A read-only snapshot of the durable queue, so an async worker isn't operated
 * blind.
 *
 * The failure that matters is silent: a worker dies or falls behind and jobs
 * pile up with nothing running them, and — because dispatch returns
 * immediately — nobody notices until a customer's work never finishes. This
 * prints, per lane, how deep the backlog is, how much is in flight, how old the
 * oldest waiting task is (the real "is it keeping up?" signal), and how much has
 * drained in the recent window. Poll it over SSH, or wire a monitor to it.
 */
final class WorkerStatsCommand implements Command
{
    public function __construct(
        private readonly TaskRecordDatastore $datastore,
        private readonly OutputStrategy $output,
    ) {
    }

    public function getSignature(): string
    {
        return 'worker:stats {--completed-window=3600:Seconds of history for the completed-count column}';
    }

    public function getDescription(): string
    {
        return 'Show durable task-queue depth per lane: pending, processing, oldest-pending age, and recent completions.';
    }

    public function handle(Input $input): int
    {
        $window = max(1, (int) $input->getParam('completed-window', 3600));

        $stats = $this->datastore->getQueueStats();
        $completed = $this->datastore->completedCountsSince($window);

        $lanes = array_unique(array_merge(array_keys($stats), array_keys($completed)));
        sort($lanes);

        if ($lanes === []) {
            $this->output->info('Queue empty — no pending, processing, or recently completed tasks.');
            return 0;
        }

        $completedHeader = "Completed ({$window}s)";
        $headers = ['Lane', 'Pending', 'Processing', 'Oldest pending', $completedHeader];

        // Rows are keyed by header: the OutputStrategy reads $row[$header], and
        // not every implementation normalizes positional rows.
        $rows = [];
        foreach ($lanes as $lane) {
            $laneStats = $stats[$lane] ?? ['pending' => 0, 'processing' => 0, 'oldestPendingSeconds' => null];
            $oldest = $laneStats['oldestPendingSeconds'];

            $rows[] = [
                'Lane' => (string) $lane,
                'Pending' => (string) ($laneStats['pending'] ?? 0),
                'Processing' => (string) ($laneStats['processing'] ?? 0),
                'Oldest pending' => $oldest === null ? '-' : $this->humanizeAge((int) $oldest),
                $completedHeader => (string) ($completed[$lane] ?? 0),
            ];
        }

        $this->output->table($rows, $headers);

        return 0;
    }

    /**
     * A rough, human-scannable age. The point is spotting a lane that's stuck
     * (oldest pending climbing into minutes/hours), not precision.
     */
    private function humanizeAge(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . 's';
        }

        if ($seconds < 3600) {
            return intdiv($seconds, 60) . 'm';
        }

        return intdiv($seconds, 3600) . 'h' . intdiv($seconds % 3600, 60) . 'm';
    }
}

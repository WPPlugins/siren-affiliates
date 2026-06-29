<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\WordPress\Integration\Services\WordPressTablesStatusContributor;

/**
 * Attaches WordPress-specific status contributors — at minimum the
 * tables-status contributor, which enumerates every expected Siren table
 * and reports install / row-count status.
 *
 * Additional contributors (active plugins, WP version, permalinks, …) can
 * attach here as they're built.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterWordPressStatusContributors implements CanHandle
{
    public function __construct(
        protected WordPressTablesStatusContributor $tables,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }
        $event->addContributor($this->tables);
    }
}

<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Interfaces\TriggerTypeColumn;

/**
 * Once a day, through WordPress cron, adds the engagement type column if a
 * version change couldn't.
 *
 * A database user may gain the right to alter tables long after the update
 * that wanted to. Without this, the column would wait for the next release.
 * Once the column exists, a run is one read of the table's columns. No page
 * load reads or changes the table on this account.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class ScheduleTriggerTypeColumnRetry implements CanHandle
{
    public const CRON_HOOK = 'siren_add_trigger_type_column';

    /** The first try waits an hour, so a site that just updated is not slowed at once. */
    public const FIRST_DELAY_SECONDS = 3600;

    public function __construct(protected TriggerTypeColumn $column)
    {
    }

    public function handle(Event $event): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + self::FIRST_DELAY_SECONDS, 'daily', self::CRON_HOOK);
        }

        add_action(self::CRON_HOOK, [$this->column, 'add']);
    }
}

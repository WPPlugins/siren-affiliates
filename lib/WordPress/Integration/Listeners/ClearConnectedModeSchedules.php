<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Clears, once, the schedules an edition no longer runs, now that connected
 * mode ships only in the Siren Cloud connector.
 *
 * Earlier versions scheduled two WordPress cron events for connected mode,
 * the queue sweep and the daily report to Siren Cloud, on every site, and
 * could leave connected-mode tasks waiting in Action Scheduler. An edition
 * registers neither the cron callbacks nor the task handlers any more, so
 * those would fire into nothing forever.
 *
 * It runs on `init`, after Action Scheduler sets itself up there, and only
 * until it finishes: the option records that it did. While Action Scheduler
 * isn't ready, it leaves the option unset and tries again on the next
 * request. Only an edition registers it. The connector runs all of these.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class ClearConnectedModeSchedules implements CanHandle
{
    /** Set once everything is cleared. */
    public const OPTION = 'siren_connected_mode_schedules_cleared';

    /** Later than Action Scheduler, which sets itself up on `init` at priority 1. */
    public const PRIORITY = 20;

    /** The WordPress cron events connected mode scheduled. */
    public const CRON_HOOKS = [
        'siren_sweep_queues',
        'siren_report_site_state',
    ];

    /** The connected-mode tasks, by the id each queues under. */
    public const TASK_IDS = [
        'siren_prime_checkout_records',
        'siren_connect_check_reachability',
        'siren_connect_delete_local_data',
        'siren_connect_finish_disconnect',
        'siren_connect_forward_order',
        'siren_connect_report_site_state',
        'siren_connect_reraise_cloud_event',
        'siren_connect_retry_lost_refresh',
        'siren_drain_queue',
    ];

    /** The Action Scheduler group PHPNomad queues tasks in. */
    public const GROUP = 'phpnomad';

    public function handle(Event $event): void
    {
        if (get_option(self::OPTION)) {
            return;
        }

        add_action('init', [$this, 'clear'], self::PRIORITY);
    }

    /**
     * Clears the cron events and the queued tasks, and records that it did
     * only once both are gone.
     */
    public function clear(): void
    {
        foreach (self::CRON_HOOKS as $hook) {
            wp_clear_scheduled_hook($hook);
        }

        if (!class_exists('ActionScheduler') || !\ActionScheduler::is_initialized() || !function_exists('as_unschedule_all_actions')) {
            return;
        }

        foreach (self::TASK_IDS as $taskId) {
            as_unschedule_all_actions('phpnomad_task_' . $taskId, null, self::GROUP);
        }

        update_option(self::OPTION, time(), false);
    }
}

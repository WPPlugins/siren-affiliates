<?php

namespace Siren\WordPress\Handoff\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Core\Interfaces\QueuedEngineWork;
use Siren\WordPress\Handoff\EditionGuard;

/**
 * Hands the store to the Siren Cloud connector once this edition has
 * finished the engine work it queued.
 *
 * Runs in the edition the connector waits on, while it finishes
 * ({@see EditionGuard::FINISHING}). It looks as each request ends. When its
 * queue held nothing at two looks far enough apart, it marks the store
 * handed over and notes its own tier and version, which the connector checks
 * before it reads the edition's tables. From the next request the edition
 * stands down and the connector runs the move. It looks at most every
 * {@see CHECK_SECONDS}, so a busy store doesn't count its queue on every
 * request.
 *
 * Every request that runs as the edition while the connector waits on it
 * also notes when it ended ({@see EditionGuard::stampActivity()}), handed
 * over or not. A long request, such as a WP-CLI command or a bulk action,
 * that booted as the edition and kept writing after the handover is then
 * copied before the move switches over.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class HandOverToConnector implements CanHandle
{
    /** The transient that spaces out the looks. */
    public const THROTTLE = 'siren_handoff_checked';

    /** How often the edition looks at its queue while the connector waits. */
    public const CHECK_SECONDS = 15;

    public function __construct(protected QueuedEngineWork $engineWork)
    {
    }

    public function handle(Event $event): void
    {
        // Looked at as the request ends, so engine work this request queued
        // is counted. Action Scheduler has set up its store by then.
        add_action('shutdown', [$this, 'handOverWhenDone']);
    }

    /**
     * Marks the store handed over when this edition is the one the connector
     * waits on and its queue held no engine work at two looks at least
     * {@see EditionGuard::QUIET_SECONDS} apart. A request that booted as the
     * edition before the first look has ended by the second.
     */
    public function handOverWhenDone(): void
    {
        if (!defined('SIREN_PLUGIN_FILE')) {
            return;
        }

        $record = EditionGuard::record();

        if ($record === null || $record['state'] === EditionGuard::MOVED) {
            return;
        }

        if ($record['edition'] !== plugin_basename((string) constant('SIREN_PLUGIN_FILE')) || !EditionGuard::isActive($record['connector'])) {
            return;
        }

        // This request ran as the edition, and may have written its tables,
        // even if the store was handed over while it ran. The move copies
        // again unless its copy started after this.
        EditionGuard::stampActivity(time());

        if ($record['state'] !== EditionGuard::FINISHING) {
            return;
        }

        if (get_transient(self::THROTTLE) !== false) {
            return;
        }

        set_transient(self::THROTTLE, 1, self::CHECK_SECONDS);
        $now = time();

        if ($this->engineWork->pending() > 0) {
            if ($record['quietSince'] !== null) {
                EditionGuard::save(['quietSince' => null] + $record);
            }

            return;
        }

        if ($record['quietSince'] === null || $now - $record['quietSince'] < EditionGuard::QUIET_SECONDS) {
            if ($record['quietSince'] === null) {
                EditionGuard::save(['quietSince' => $now] + $record);
            }

            return;
        }

        EditionGuard::save([
            'tier' => defined('SIREN_TIER_ACTIVE') ? (string) constant('SIREN_TIER_ACTIVE') : $record['tier'],
            'version' => defined('SIREN_PLUGIN_VERSION') ? (string) constant('SIREN_PLUGIN_VERSION') : $record['version'],
            'state' => EditionGuard::HANDED_OVER,
            'handedOverAt' => $now,
            'quietSince' => null,
        ] + $record);
    }
}

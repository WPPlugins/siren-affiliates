<?php

namespace Siren\Utilities\Core\Models;

/**
 * How long a log entry is kept, in one place for every platform.
 *
 * Entries are for finding out why something failed, and what a person did a
 * few weeks ago no longer helps. A log line can carry a stray name or
 * address that slipped past the logger's redaction, so entries do not
 * outlast the period an incident is likely to be looked into.
 *
 * @see \Siren\Utilities\Service\Services\LogRetentionService
 */
final class LogRetention
{
    public const DAYS = 90;
}

<?php

namespace Siren\Core\Service\Strategies;

use Exception;
use Siren\Vendor\PHPNomad\Core\Strategies\Logger as FrameworkLogger;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;

/**
 * The logger, with one rule added: a record that was not found is not a
 * critical failure.
 *
 * `logException()` logs at CRITICAL unless the caller names a level, and
 * CRITICAL is the level that pages a person. A {@see RecordNotFoundException}
 * extends the datastore error, so every `catch (DatastoreErrorException $e)`
 * around a lookup also catches "no such row" and logged it at CRITICAL: a
 * visitor arriving with a stale tracking cookie, a note about a conversion
 * whose engagement was deleted, a program removed while a sale was in flight.
 * None of those is an outage.
 *
 * A missing record that reaches `logException()` with no level is logged at
 * WARNING. It is still written, with the same context, so a real data fault
 * can be found. A caller that does consider a missing record critical says so
 * by passing the level.
 */
class Logger extends FrameworkLogger
{
    /**
     * @param array<mixed> $context
     * @param 'alert'|'critical'|'debug'|'emergency'|'error'|'info'|'notice'|'warning'|null $level A {@see LoggerLevel} value. Null picks the level from the exception.
     * @return void
     */
    public function logException(Exception $e, string $message = '', array $context = [], $level = null)
    {
        if (!$level && $e instanceof RecordNotFoundException) {
            $level = LoggerLevel::Warning;
        }

        parent::logException($e, $message, $context, $level);
    }
}

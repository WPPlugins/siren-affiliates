<?php

namespace Siren\RuleTriggers\Core\Traits;

use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;

/**
 * Logs anything thrown, `\Error` included, at the level the caller picks.
 *
 * `logException()` takes an `\Exception`, and an `\Error` is not one. So an
 * `\Exception` goes through `logException()` and any other throwable through
 * the logger method for the level, with `exception` in the context as its
 * class, message, file and line. Production's default level is critical, so
 * a caller always names the level it means.
 *
 * The class using it holds the logger as `$logger`.
 *
 * @property-read \PHPNomad\Logger\Interfaces\LoggerStrategy $logger
 */
trait LogsThrowablesAtLevel
{
    /**
     * @param array<string, mixed> $context
     * @param LoggerLevel::* $level
     */
    protected function logThrowable(\Throwable $e, string $message, array $context = [], string $level = LoggerLevel::Error): void
    {
        if ($e instanceof \Exception) {
            $this->logger->logException($e, $message, $context, $level);

            return;
        }

        $this->logger->{$level}($message, $context + ['exception' => [
            'class' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]]);
    }
}

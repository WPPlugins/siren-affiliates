<?php

namespace Siren\Core\Support;

use Throwable;

/**
 * Hands any Throwable to LoggerStrategy::logException(), which takes an
 * Exception only.
 *
 * An Exception goes as it is. An \Error, such as a TypeError, goes as a plain
 * Exception that carries its message once and chains nothing, since a logger
 * that prints the chain would print the message twice. Its class, file and
 * line go in the context under `thrown`, so the line still says what was
 * thrown and where.
 *
 *     $this->logger->logException(
 *         LoggableThrowable::exception($e),
 *         'Could not purge the stale rows.',
 *         LoggableThrowable::context($e, ['purged' => $purged])
 *     );
 */
final class LoggableThrowable
{
    public static function exception(Throwable $e): \Exception
    {
        return $e instanceof \Exception ? $e : new \Exception($e->getMessage(), (int) $e->getCode());
    }

    /**
     * The context to log with, plus `thrown` for a Throwable that is not an Exception.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function context(Throwable $e, array $context = []): array
    {
        if ($e instanceof \Exception) {
            return $context;
        }

        return $context + ['thrown' => ['class' => get_class($e), 'file' => $e->getFile(), 'line' => $e->getLine()]];
    }
}

<?php

namespace Siren\Core\Service\Traits;

use Throwable;

/**
 * Safely logs caught throwables.
 *
 * LoggerStrategy::logException() has a native Exception type hint, so passing
 * a caught \Error to it raises a TypeError inside the catch block — turning a
 * contained failure into an uncaught fatal (a white screen when the catch
 * wraps checkout/cart hooks). This trait routes non-Exception throwables to
 * critical() instead.
 *
 * Requires a LoggerStrategy $logger property on the using class.
 */
trait LogsThrowables
{
    /**
     * Logs a caught throwable without risking a TypeError on \Error instances.
     *
     * @param Throwable $e
     * @param string $message
     * @param mixed[] $context
     */
    protected function logThrowable(Throwable $e, string $message = '', array $context = []): void
    {
        if ($e instanceof \Exception) {
            $this->logger->logException($e, $message, $context);

            return;
        }

        $context['throwable'] = get_class($e) . ': ' . $e->getMessage();
        $this->logger->critical($message !== '' ? $message : $e->getMessage(), $context);
    }
}

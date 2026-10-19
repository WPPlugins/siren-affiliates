<?php

namespace Siren\Utilities\Service\Services;

use Siren\Vendor\PHPNomad\Core\Events\ItemLogged;

/**
 * Captures fatal PHP errors and uncaught exceptions into the Siren log.
 *
 * PHP fatals (E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR)
 * bypass set_error_handler(). The only reliable way to observe them is
 * register_shutdown_function() + error_get_last(). Uncaught exceptions
 * escape any surrounding try/catch, so set_exception_handler() catches
 * those separately.
 *
 * Writes go directly to {@see UtilitiesLogService::record()} rather than through
 * the normal LoggerStrategy pipeline, because the pipeline can itself be
 * unreachable from shutdown context (event strategy may already be torn down).
 *
 * Handlers chain to any previously-registered handler so WP's wp_die, Xdebug
 * formatters, and other plugins continue to behave as before. We only add
 * a log side-effect, we don't replace the display behavior. Where no handler
 * was registered before, the exception is thrown again after it is logged, so
 * PHP's own handling (the error output and a non-zero exit) still happens.
 */
class FatalErrorCapture
{
    private const FATAL_MASK = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;

    private bool $registered = false;

    /** Set once an uncaught exception has been logged and handed back to PHP. */
    private bool $rethrown = false;

    public function __construct(
        protected UtilitiesLogService $logs,
    ) {
    }

    public function register(): void
    {
        if ($this->registered) {
            return;
        }
        $this->registered = true;

        $previousException = set_exception_handler(function (\Throwable $e): void {
            $this->logThrowable($e);

            // No other handler was installed, so before this class existed
            // PHP itself would have ended the process: print the error and
            // exit 255. Installing a handler replaces that. PHP treats the
            // exception as handled and exits 0, and a console command that
            // died looked like one that worked. Throwing it again from inside
            // the handler hands it back to PHP, which fails as it always did.
            // The shutdown function below would log that fatal a second
            // time, so it is told this one is already recorded.
            $this->rethrown = true;

            throw $e;
        });

        if ($previousException !== null) {
            set_exception_handler(function (\Throwable $e) use ($previousException): void {
                try {
                    $this->logThrowable($e);
                } finally {
                    $previousException($e);
                }
            });
        }

        register_shutdown_function(function (): void {
            $error = error_get_last();
            if ($error === null || $this->rethrown) {
                return;
            }
            $type = $error['type'];
            if (($type & self::FATAL_MASK) === 0) {
                return;
            }
            $this->writeCritical(
                sprintf('Fatal PHP error: %s', $error['message']),
                [
                    'type' => $this->describeErrorType($type),
                    'file' => $error['file'],
                    'line' => $error['line'],
                ]
            );
        });
    }

    /**
     * @param array<string, mixed> $context
     */
    private function writeCritical(string $message, array $context): void
    {
        try {
            $this->logs->record(ItemLogged::CRITICAL, $message, $context);
        } catch (\Throwable) {
            // Swallowed. We're almost certainly in shutdown context and
            // there's nothing useful to do on a write failure.
        }
    }

    private function logThrowable(\Throwable $e): void
    {
        $this->writeCritical(
            sprintf('Uncaught %s: %s', get_class($e), $e->getMessage()),
            [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]
        );
    }

    private function describeErrorType(int $type): string
    {
        return match ($type) {
            E_ERROR => 'E_ERROR',
            E_PARSE => 'E_PARSE',
            E_CORE_ERROR => 'E_CORE_ERROR',
            E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            E_USER_ERROR => 'E_USER_ERROR',
            default => 'type=' . $type,
        };
    }
}

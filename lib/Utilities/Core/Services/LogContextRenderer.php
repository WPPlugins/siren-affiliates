<?php

namespace Siren\Utilities\Core\Services;

use Throwable;

/**
 * Renders log context into a JSON-encodable shape for the log sinks.
 *
 * {@see \PHPNomad\Logger\Traits\CanLogException} stashes the raw Throwable
 * under `context['exception']`. A Throwable json_encodes to `{}` — so without
 * this, a CRITICAL alert forwards empty diagnostics ("[Siren CRITICAL] -"
 * with no body). This flattens the exception (and its `previous` chain) into
 * class + message + file:line + a trimmed trace BEFORE encoding, so alerts and
 * stderr lines actually carry the information an on-call human needs.
 *
 * Every sink reads through this one class, so a log entry says the same thing
 * on stderr, in an alert email and in the log table.
 *
 * @see \Siren\SaaS\Listeners\StderrLogListener
 * @see \Siren\SaaS\Listeners\CriticalAlertListener
 * @see \Siren\Utilities\Service\Services\UtilitiesLogService
 */
class LogContextRenderer
{
    /** Cap the rendered trace so a deep stack can't bloat an alert email. */
    protected const TRACE_LINES = 20;

    /** Cap how far down the `previous` chain we walk. */
    protected const MAX_PREVIOUS_DEPTH = 5;

    /**
     * Returns a copy of the context with any Throwable under `exception`
     * replaced by a structured, encodable summary. All other keys pass
     * through untouched.
     *
     * @param array<mixed> $context
     * @return array<mixed>
     */
    public function render(array $context): array
    {
        if (isset($context['exception']) && $context['exception'] instanceof Throwable) {
            $context['exception'] = $this->renderThrowable($context['exception']);
        }

        return $context;
    }

    /**
     * Builds the one-line headline of a log entry, so the line says what failed.
     *
     * {@see \PHPNomad\Logger\Traits\CanLogException} joins the caller's label
     * and the exception message with " - ". Many callers pass no label, and
     * some exceptions carry no message (the vendor query strategy throws a
     * bare RecordNotFoundException), so the headline came out as " - " and a
     * CRITICAL line read `[CRITICAL]  - ` with the cause buried in JSON.
     *
     * - The stray " - " joiner is trimmed.
     * - An empty headline becomes the exception's class and where it was thrown.
     * - A datastore error only says "Failed to execute query.", by design, so
     *   that SQL never reaches a client. The driver's message is on the chained
     *   exception. It is added here, because a log line is where it belongs.
     *
     * @param array<mixed> $context The raw context, before render().
     */
    public function headline(string $message, array $context): string
    {
        $headline = trim($message, " -\t\n\r");
        $exception = ($context['exception'] ?? null) instanceof Throwable ? $context['exception'] : null;

        if ($exception === null) {
            return $headline;
        }

        if ($headline === '') {
            $headline = $exception->getMessage() !== ''
                ? $exception->getMessage()
                : $this->shortClass($exception) . ' with no message, thrown at ' . basename($exception->getFile()) . ':' . $exception->getLine();
        }

        $root = $exception;
        $depth = 0;

        while ($root->getPrevious() instanceof Throwable && $depth < self::MAX_PREVIOUS_DEPTH) {
            $root = $root->getPrevious();
            $depth++;
        }

        if ($root !== $exception && $root->getMessage() !== '' && !str_contains($headline, $root->getMessage())) {
            $headline = rtrim($headline, '.') . '. Caused by: ' . $root->getMessage();
        }

        return $headline;
    }

    protected function shortClass(Throwable $e): string
    {
        $parts = explode('\\', get_class($e));

        return (string) end($parts);
    }

    /**
     * Flattens a Throwable (and its cause chain) into an encodable array.
     *
     * @param Throwable $e
     * @param int $depth Current position in the `previous` chain.
     * @return array<string, mixed>
     */
    protected function renderThrowable(Throwable $e, int $depth = 0): array
    {
        $rendered = [
            'class' => get_class($e),
            'message' => $e->getMessage(),
            'location' => $e->getFile() . ':' . $e->getLine(),
            'trace' => $this->trimTrace($e),
        ];

        $previous = $e->getPrevious();
        if ($previous instanceof Throwable && $depth < self::MAX_PREVIOUS_DEPTH) {
            $rendered['previous'] = $this->renderThrowable($previous, $depth + 1);
        }

        return $rendered;
    }

    /**
     * Returns the exception trace as a string, capped to TRACE_LINES frames.
     *
     * @param Throwable $e
     * @return string
     */
    protected function trimTrace(Throwable $e): string
    {
        $lines = explode("\n", $e->getTraceAsString());

        if (count($lines) <= self::TRACE_LINES) {
            return $e->getTraceAsString();
        }

        $kept = array_slice($lines, 0, self::TRACE_LINES);
        $kept[] = '  ... (' . (count($lines) - self::TRACE_LINES) . ' more frames)';

        return implode("\n", $kept);
    }
}

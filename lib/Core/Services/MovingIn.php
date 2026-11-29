<?php

namespace Siren\Core\Services;

/**
 * Whether the rows being written are a store's records moving in, such as a
 * WordPress site's move to Siren Cloud, rather than something happening now.
 *
 * A moved record is history. A listener that keeps a fact about the moment
 * a record is made, such as a person joining on their way in or a reward
 * earned before its collaborator was active, would read the move as that
 * moment and record something the store never saw. Such a listener asks
 * {@see isRunning()} and records nothing for a moved row. The move records
 * what it knows itself.
 *
 * Static, because the listeners that read it run inside the datastore
 * writes of the move and are built long before it starts.
 */
final class MovingIn
{
    /** How many runs are open, so a nested run does not end the outer one. */
    private static int $depth = 0;

    /**
     * Runs the work as records moving in.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function run(callable $work): mixed
    {
        self::$depth++;

        try {
            return $work();
        } finally {
            self::$depth--;
        }
    }

    /** Whether the rows being written now are records moving in. */
    public static function isRunning(): bool
    {
        return self::$depth > 0;
    }
}

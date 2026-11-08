<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A program was saved through the REST API, which is how the dashboard does
 * it. The route raises it only after the save and the listeners of the
 * program's action event finished writing its related rows, so `$after` holds
 * what the program now is.
 *
 * Both lists describe the program's settings in words a merchant reads, as
 * `label => value`. They are not raised for a program a recipe or a migration
 * writes, since those never go through the route.
 *
 * @see \Siren\Programs\Service\Services\ProgramSettingsSnapshot
 * @see \Siren\Programs\Rest\Service\UpdateProgram
 */
final class ProgramSettingsChanged implements Event
{
    /**
     * @param array<string, string> $before The program's settings before the save.
     * @param array<string, string> $after The program's settings after it.
     */
    public function __construct(
        public readonly int $programId,
        public readonly array $before,
        public readonly array $after
    ) {
    }

    public static function getId(): string
    {
        return 'program_settings_changed';
    }
}

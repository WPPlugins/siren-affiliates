<?php

namespace Siren\ProgramGroups\Core\Interfaces;

interface ProgramSorterStrategy
{
    /**
     * Sorts the provided programs.
     *
     * @param array $programs
     * @param int $opportunityId
     * @return array Array of programs in the order they should run.
     */
    public function sortPrograms(array $programs, int $opportunityId): array;

    /**
     * Returns a human-readable name for the sorting strategy used in UI display and selection.
     *
     * @return string The display name of the sorting strategy.
     */
    public function getName(): string;

    /**
     * @return string
     */
    public function getDescription(): string;

    /**
     * Returns a unique identifier for this program sorting strategy used to distinguish between different sorting implementations.
     *
     * @return string A unique string identifier in camelCase format (e.g., 'oldestBindingWins', 'newestBindingWins').
     */
    public static function getId(): string;
}
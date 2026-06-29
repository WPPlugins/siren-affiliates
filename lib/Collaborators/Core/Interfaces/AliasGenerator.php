<?php
namespace Siren\Collaborators\Core\Interfaces;

interface AliasGenerator
{
    /**
     * Generates a unique identifier.
     *
     * @param string $type The alias type to generate.
     * @return string The generated unique alias for the type.
     */
    public function generateUniqueAlias(string $type): string;
}
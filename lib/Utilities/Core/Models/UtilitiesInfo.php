<?php

namespace Siren\Utilities\Core\Models;

/**
 * Immutable envelope produced by {@see \Siren\Utilities\Service\Factories\UtilitiesInfoFactory::make()}.
 *
 * Carries the generation timestamp and every contributed section so the admin
 * UI can render the full utilities-info payload without further coordination.
 */
final class UtilitiesInfo
{
    public readonly string $generatedAt;

    /** @var list<UtilitiesInfoSection> */
    public readonly array $sections;

    /**
     * @param list<UtilitiesInfoSection> $sections
     */
    public function __construct(string $generatedAt, array $sections)
    {
        $this->generatedAt = $generatedAt;
        $this->sections = $sections;
    }
}

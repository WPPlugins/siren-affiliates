<?php

namespace Siren\Utilities\Core\Interfaces;

/**
 * Contributes a labeled section to the debug info payload.
 *
 * Each implementation returns (a) a short key identifying the section
 * ("siren", "wordpress", "database", etc.), (b) a human-readable label,
 * and (c) an ordered array of rows. Each row is a label and a scalar-or-
 * small-json value. The UtilitiesInfoFactory aggregates all contributors in
 * registration order.
 *
 * Keep values copy-paste-safe: no nested closures, no large binary blobs,
 * no secrets. The debug payload is shown in the admin UI and often shared
 * with support.
 *
 * @see \Siren\Utilities\Service\Factories\UtilitiesInfoFactory
 */
interface UtilitiesInfoContributor
{
    public function getKey(): string;

    public function getLabel(): string;

    /**
     * @return array<string, string|int|float|bool|null|array<mixed>>
     */
    public function getRows(): array;
}

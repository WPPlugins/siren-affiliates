<?php

namespace Siren\Utilities\Service\Contributors;

use Siren\Core\Interfaces\VersionProvider;
use Siren\Utilities\Core\Interfaces\UtilitiesInfoContributor;

/**
 * Platform-agnostic Siren core info: version, PHP version, env type.
 *
 * Always registered. Present on every tier / platform.
 *
 * @see \Siren\Utilities\Core\Interfaces\UtilitiesInfoContributor
 */
class SirenCoreUtilitiesContributor implements UtilitiesInfoContributor
{
    public function __construct(
        protected VersionProvider $versions,
    ) {
    }

    public function getKey(): string
    {
        return 'siren';
    }

    public function getLabel(): string
    {
        return 'Siren';
    }

    /**
     * @return array<string, string|int|float|bool|null|array<mixed>>
     */
    public function getRows(): array
    {
        return [
            'version' => $this->versions->getVersion(),
            'phpVersion' => PHP_VERSION,
            'phpSapi' => PHP_SAPI,
            'memoryLimit' => (string) ini_get('memory_limit'),
            'maxExecutionTime' => (string) ini_get('max_execution_time'),
            'timezone' => date_default_timezone_get(),
        ];
    }
}

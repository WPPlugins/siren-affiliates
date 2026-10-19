<?php

namespace Siren\Utilities\Service\Contributors;

use Siren\Utilities\Core\Interfaces\UtilitiesExposurePolicy;
use Siren\Core\Interfaces\VersionProvider;
use Siren\Utilities\Core\Interfaces\StatusContributor;

/**
 * Environment summary: Siren version, PHP version, memory / time limits.
 *
 * These rows are all informational. They can't trip a real problem on their
 * own. So their status is always 'info'. (A very old PHP version could
 * arguably warn, but that decision belongs in the version-check contributor
 * once we have one, not here.)
 */
class SirenEnvStatusContributor implements StatusContributor
{
    public function __construct(
        protected VersionProvider $versions,
        protected UtilitiesExposurePolicy $exposure,
    ) {
    }

    public function getKey(): string
    {
        return 'environment';
    }

    public function getLabel(): string
    {
        return 'Environment';
    }

    public function getRows(): array
    {
        // Where the server is shared (Siren Cloud), how it is set up is not
        // the org's to see. The Siren version still helps support.
        if (!$this->exposure->showsServerDetails()) {
            return [
                ['label' => 'Siren version', 'value' => $this->versions->getVersion(), 'status' => 'info'],
            ];
        }

        return [
            ['label' => 'Siren version', 'value' => $this->versions->getVersion(), 'status' => 'info'],
            ['label' => 'PHP version', 'value' => PHP_VERSION, 'status' => 'info'],
            ['label' => 'PHP SAPI', 'value' => PHP_SAPI, 'status' => 'info'],
            ['label' => 'Memory limit', 'value' => (string) ini_get('memory_limit'), 'status' => 'info'],
            ['label' => 'Max execution time', 'value' => (string) ini_get('max_execution_time'), 'status' => 'info'],
            ['label' => 'Timezone', 'value' => date_default_timezone_get(), 'status' => 'info'],
        ];
    }
}

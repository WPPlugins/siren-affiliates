<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Update\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class PlatformUpdateRequested implements Event
{

    protected string $currentVersion;
    protected string $targetVersion;

    public function __construct(string $currentVersion, string $targetVersion)
    {
        $this->currentVersion = $currentVersion;
        $this->targetVersion = $targetVersion;
    }

    public function getCurrentVersion(): string
    {
        return $this->currentVersion;
    }

    public function getTargetVersion(): string
    {
        return $this->targetVersion;
    }

    public static function getId(): string
    {
        return 'platform_update_requested';
    }
}
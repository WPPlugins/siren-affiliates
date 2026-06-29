<?php

namespace Siren\Utilities\Core\Adapters;

use Siren\Vendor\PHPNomad\Core\Events\ItemLogged;

/**
 * Bidirectional adapter between the {@see ItemLogged} integer severity codes
 * Siren actually stores and the PSR-3 level names the log UI + filters use.
 */
class LogLevelAdapter
{
    /**
     * Severity code → canonical level name.
     */
    public function severityToLevel(int $severity): string
    {
        return match ($severity) {
            ItemLogged::DEBUG => 'debug',
            ItemLogged::INFO => 'info',
            ItemLogged::NOTICE => 'notice',
            ItemLogged::WARNING => 'warning',
            ItemLogged::ERROR => 'error',
            ItemLogged::CRITICAL => 'critical',
            ItemLogged::ALERT => 'alert',
            ItemLogged::EMERGENCY => 'emergency',
            default => 'info',
        };
    }

    /**
     * Level name → severity code, or null if the name isn't recognised.
     */
    public function levelToSeverity(string $level): ?int
    {
        return match (strtolower($level)) {
            'debug' => ItemLogged::DEBUG,
            'info' => ItemLogged::INFO,
            'notice' => ItemLogged::NOTICE,
            'warning' => ItemLogged::WARNING,
            'error' => ItemLogged::ERROR,
            'critical' => ItemLogged::CRITICAL,
            'alert' => ItemLogged::ALERT,
            'emergency' => ItemLogged::EMERGENCY,
            default => null,
        };
    }

    /**
     * Full canonical level set in descending severity order, keyed for use
     * with HTML selects or filter chips (label same as key for now).
     *
     * @return array<string, string>
     */
    public function levelChoices(): array
    {
        return [
            'emergency' => 'emergency',
            'alert' => 'alert',
            'critical' => 'critical',
            'error' => 'error',
            'warning' => 'warning',
            'notice' => 'notice',
            'info' => 'info',
            'debug' => 'debug',
        ];
    }
}

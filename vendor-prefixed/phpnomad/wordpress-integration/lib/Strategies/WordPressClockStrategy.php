<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use DateTimeImmutable;
use DateTimeZone;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\CanFormatLocalizedDate;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\CanFormatRelativeTime;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\ClockStrategy;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\HasLocale;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\HasTimezone;

class WordPressClockStrategy implements
    ClockStrategy,
    HasTimezone,
    HasLocale,
    CanFormatLocalizedDate,
    CanFormatRelativeTime
{
    public function now(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface(current_datetime());
    }

    public function getTimezone(): DateTimeZone
    {
        return wp_timezone();
    }

    public function getLocale(): string
    {
        return determine_locale();
    }

    public function formatLocalized(DateTimeImmutable $instant, string $format): string
    {
        return (string) wp_date($format, $instant->getTimestamp(), $instant->getTimezone());
    }

    public function relative(DateTimeImmutable $instant): string
    {
        $now = $this->now();
        $diff = human_time_diff($instant->getTimestamp(), $now->getTimestamp());

        if ($instant < $now) {
            return sprintf(__('%s ago'), $diff);
        }

        return sprintf(__('in %s'), $diff);
    }
}

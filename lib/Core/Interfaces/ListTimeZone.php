<?php

namespace Siren\Core\Interfaces;

/**
 * The time zone a list's day filter counts days in, so a link from a number
 * dated by day lands on the same records. Everything stored stays in UTC.
 */
interface ListTimeZone
{
    public function timeZone(): string;
}

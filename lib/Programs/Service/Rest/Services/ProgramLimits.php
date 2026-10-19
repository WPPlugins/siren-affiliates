<?php

namespace Siren\Programs\Service\Rest\Services;

/**
 * Numeric limits for a program's settings.
 */
class ProgramLimits
{
    /** Smallest commission rate a new program may have, in percent. */
    public const MIN_PERCENT = 0.01;

    /**
     * Largest commission rate, in percent. Above 100 a program would pay out
     * more than each sale brought in.
     */
    public const MAX_PERCENT = 100;

    /** Longest period accepted, in days: ten years. */
    public const MAX_DAYS = 3650;
}

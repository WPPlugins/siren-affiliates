<?php

namespace Siren\Engagements\Core\Interfaces;

/**
 * Which edition of Siren is running, in the words the event catalog uses.
 *
 * Core code runs on every platform, so each platform binds its own answer.
 * WordPress reads the edition its build wrote, and Siren Cloud is `cloud`.
 */
interface InstalledEdition
{
    public const LITE = 'lite';
    public const ESSENTIALS = 'essentials';
    public const PLUS = 'plus';
    public const PRO = 'pro';
    /** A WordPress site that reads its records from Siren Cloud. */
    public const CONNECTOR = 'connector';
    public const CLOUD = 'cloud';

    /** One of the constants above. */
    public function slug(): string;
}

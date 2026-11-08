<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Interfaces;

/**
 * A task with a claim priority. Higher runs first within a lane; tasks
 * without this interface run at priority 0.
 */
interface HasPriority
{
    public function priority(): int;
}

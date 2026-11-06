<?php
/**
 * @license proprietary
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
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

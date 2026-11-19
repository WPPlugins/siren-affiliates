<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Traits;

use DateTime;

trait WithModifiedDate
{
    protected DateTime $modifiedDate;

    /**
     * Gets the item's modified date.
     *
     * @return DateTime
     */
    public function getModifiedDate(): DateTime
    {
        return $this->modifiedDate;
    }
}
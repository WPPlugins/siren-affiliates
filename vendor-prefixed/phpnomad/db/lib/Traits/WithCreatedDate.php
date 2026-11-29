<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Traits;

use DateTime;

trait WithCreatedDate
{
    protected DateTime $createdDate;

    /**
     * Gets the item's created date.
     *
     * @return DateTime
     */
    public function getCreatedDate(): DateTime
    {
        return $this->createdDate;
    }
}
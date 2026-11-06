<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Framework\Interfaces\MayHaveAssociatedInteractorId;
use Siren\Vendor\PHPNomad\Framework\Traits\WithAssociatedInteractorId;

class SiteVisited implements Event, MayHaveAssociatedInteractorId
{
    use WithAssociatedInteractorId;

    public function __construct(?int $associatedId)
    {
        $this->interactorId = $associatedId;
    }

    public static function getId(): string
    {
        return 'site_visited';
    }
}
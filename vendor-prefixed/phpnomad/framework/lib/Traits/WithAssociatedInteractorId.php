<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Traits;

trait WithAssociatedInteractorId
{
    protected ?int $interactorId;

    public function getInteractorId(): ?int
    {
        return $this->interactorId;
    }
}
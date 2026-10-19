<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 18-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Interfaces;

interface MayHaveAssociatedInteractorId
{
    public function getInteractorId(): ?int;
}
<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;


use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;

interface HasValidations
{
    /**
     * @return array<string, ValidationSet> Validation set keyed by the field it validates against.
     */
    public function getValidations(): array;
}
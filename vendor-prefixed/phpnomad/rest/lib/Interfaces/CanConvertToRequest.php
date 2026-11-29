<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

interface CanConvertToRequest
{
    public function toRequest($input): Request;
}
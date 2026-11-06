<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Interfaces;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;

interface CanConvertToAuthUser
{
    public function getAuthUser(): User;
}
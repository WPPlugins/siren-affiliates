<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

class BasicTypes
{
    use Enum;

    public const Boolean = "boolean";
    public const Integer = "integer";
    public const Float = "double";
    public const String = "string";
    public const Array = "array";
    public const Object = "object";
    public const Null = "null";
}
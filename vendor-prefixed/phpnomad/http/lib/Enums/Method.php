<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Http\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

class Method
{
    use Enum;

    public const Get = 'GET';
    public const Post = 'POST';
    public const Put = 'PUT';
    public const Delete = 'DELETE';
    public const Patch = 'PATCH';
    public const Options = 'OPTIONS';
}
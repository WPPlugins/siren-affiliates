<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

class ActionTypes
{
    use Enum;

    public const Create = 'create';
    public const Read = 'read';
    public const Update = 'update';
    public const Delete = 'delete';
}
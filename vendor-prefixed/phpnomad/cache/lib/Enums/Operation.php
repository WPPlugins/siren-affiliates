<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Cache\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

class Operation
{
    use Enum;

    public const Create = 'create';
    public const Read = 'read';
    public const Update = 'update';
    public const Delete = 'delete';

    /**
     * @param string $operation
     * @return bool
     */
    public static function isInvalidatingOperation(string $operation): bool
    {
        return in_array($operation, [static::Update, static::Delete]);
    }
}
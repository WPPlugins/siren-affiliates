<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\SafeMySql\Integration\Exceptions;

use RuntimeException;
use Throwable;

/** Preserves mysqli's numeric error and SQL state when SafeMySQL reports an error. */
final class MysqliDriverException extends RuntimeException
{
    public function __construct(string $message, int $code, public readonly ?string $sqlState, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}

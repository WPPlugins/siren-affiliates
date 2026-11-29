<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\JsonSchema\Exceptions;

use Exception;
use Siren\Vendor\PHPNomad\JsonSchema\ValidationFailure;
use Throwable;

final class ValidationError extends Exception
{
    /**
     * @param ValidationFailure[] $failures
     */
    public function __construct(
        public readonly array $failures,
        string $message = 'JSON Schema validation failed.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}

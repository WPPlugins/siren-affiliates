<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\JsonSchema;

final class ValidationFailure
{
    /**
     * @param string $path    Pointer to the offending location (e.g. "programs.gold.incentiveType").
     * @param string $message Human-readable description of the failure.
     * @param string $keyword JSON Schema keyword that failed — "type", "required", "enum", etc.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $message,
        public readonly string $keyword,
    ) {
    }
}

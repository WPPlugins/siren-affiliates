<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\JsonSchema\Interfaces;

use Siren\Vendor\PHPNomad\JsonSchema\Exceptions\ValidationError;

interface JsonSchemaValidatorStrategy
{
    /**
     * Validate data against a JSON Schema identified by URI or file path.
     *
     * Returns true when the data conforms to the schema. Throws
     * {@see ValidationError} carrying the full collection of failures when it
     * does not, so callers can report every violation in a single pass.
     *
     * @param array<mixed> $data      The data to validate.
     * @param string       $schemaUri A URI, file path, or identifier the
     *                                strategy can resolve to a JSON Schema
     *                                document.
     *
     * @throws ValidationError When validation fails.
     */
    public function validate(array $data, string $schemaUri): bool;
}

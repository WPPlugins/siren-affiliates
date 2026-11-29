<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Tasks\Interfaces;

use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskCreateFailedException;

interface Task
{
    public static function getId(): string;

    /**
     * Convert the task into a JSON-safe payload that can be reconstructed later using fromPayload().
     *
     * @return array
     */
    public function toPayload(): array;

    /**
     * @param array $payload
     * @return static
     * @throws TaskCreateFailedException
     */
    public static function fromPayload(array $payload): static;
}

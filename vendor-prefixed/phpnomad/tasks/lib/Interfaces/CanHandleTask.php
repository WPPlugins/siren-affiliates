<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Tasks\Interfaces;

/**
 * @template T of Task
 */
interface CanHandleTask
{
    /**
     * Runs the task logic.
     *
     * @param T $task The resolved task instance.
     */
    public function handle(Task $task): void;
}

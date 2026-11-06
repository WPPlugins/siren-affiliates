<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Blueprint;

class PlaceholderDefinition {
    public function __construct(
        public readonly string $start,
        public readonly string $end,
        protected array $input
    ) {
    }

    public function getInput(): array
    {
        return $this->input;
    }
}
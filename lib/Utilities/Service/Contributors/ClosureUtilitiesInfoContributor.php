<?php

namespace Siren\Utilities\Service\Contributors;

use Siren\Utilities\Core\Interfaces\UtilitiesInfoContributor;

/**
 * Closure-backed debug info contributor. Domains register one of these on
 * {@see \Siren\Utilities\Core\Events\UtilitiesInfoRequested} for each section they
 * want to appear on the debug panel, without each domain needing its own
 * contributor class.
 */
class ClosureUtilitiesInfoContributor implements UtilitiesInfoContributor
{
    /**
     * @param \Closure():array<string, string|int|float|bool|null|array<mixed>> $rowsResolver
     */
    public function __construct(
        protected string $key,
        protected string $label,
        protected \Closure $rowsResolver,
    ) {
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * @return array<string, string|int|float|bool|null|array<mixed>>
     */
    public function getRows(): array
    {
        return ($this->rowsResolver)();
    }
}

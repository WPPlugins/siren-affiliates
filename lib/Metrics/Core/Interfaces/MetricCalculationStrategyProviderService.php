<?php

namespace Siren\Metrics\Core\Interfaces;

interface MetricCalculationStrategyProviderService
{
    public function get(string $id): ?MetricCalculationStrategy;

    /**
     * @return string[]
     */
    public function getKeys(): array;

    /**
     * @return MetricCalculationStrategy[]
     */
    public function getAll(): array;
}

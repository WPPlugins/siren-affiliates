<?php

namespace Siren\Distributions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A distributor × metric-type pairing. Names which metric-trigger
 * strategy this distributor participates in, and which calculation
 * strategy decides who gets metric credits (and how much) when that
 * trigger fires.
 *
 * Calculation args (e.g. `value` for the `fixed` calc) are NOT stored on
 * this row — they live in `wp_siren_configs` keyed
 * `(type='distributorMetricTypeArg', subtype=<this row's id>,
 *   configKey=<argName>)`. The calc loads them itself.
 */
class DistributorMetricType implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    protected int $distributorId;
    protected string $metricType;
    protected string $calculationType;

    public function __construct(
        int    $id,
        int    $distributorId,
        string $metricType,
        string $calculationType
    )
    {
        $this->id = $id;
        $this->distributorId = $distributorId;
        $this->metricType = $metricType;
        $this->calculationType = $calculationType;
    }

    public function getDistributorId(): int
    {
        return $this->distributorId;
    }

    public function getMetricType(): string
    {
        return $this->metricType;
    }

    /**
     * Identifier of the registered MetricCalculationStrategy that decides
     * scoring for this distributor × metric type. Default is `'fixed'`.
     */
    public function getCalculationType(): string
    {
        return $this->calculationType;
    }
}

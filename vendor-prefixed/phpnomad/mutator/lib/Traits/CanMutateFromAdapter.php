<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Mutator\Traits;

use Siren\Vendor\PHPNomad\Mutator\Interfaces\MutationAdapter;

trait CanMutateFromAdapter{

    protected MutationAdapter $mutationAdapter;

    public function mutate(...$args)
    {
        $mutation = $this->mutationAdapter->convertFromSource(...$args);
        $mutation->mutate();

        return $this->mutationAdapter->convertToResult($mutation);
    }
}
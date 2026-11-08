<?php

namespace Siren\Obligations\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Obligations\Core\Enums\ObligationHoldReasons;

/**
 * `earned=1` keeps the rewards a Rewards earned number counts, so the list it opens holds
 * them: no cancelled or rejected reward, and none from a test sale.
 */
class RewardsEarnedFilterMiddleware implements Middleware
{
    public function process(Request $request): void
    {
        if ((string) $request->getParam('earned') !== '1') {
            return;
        }

        $filters = $request->getParam('_filters') ?? [];
        $filters[] = ['type' => 'AND', 'clauses' => [['column' => 'status', 'operator' => 'NOT IN', 'value' => ['cancelled', 'rejected']]]];
        $filters[] = ['type' => 'OR', 'clauses' => [
            ['column' => 'holdReason', 'operator' => 'IS NULL', 'value' => null],
            ['column' => 'holdReason', 'operator' => '!=', 'value' => ObligationHoldReasons::TestSale],
        ]];
        $request->setParam('_filters', $filters);
    }
}

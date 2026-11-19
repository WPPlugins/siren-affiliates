<?php

namespace Siren\Programs\Core\Earning;

/** What a reward is counted on: each sale, each product sold, or each lead. */
enum EarningBasis: string
{
    case Sale = 'sale';
    case Product = 'product';
    case Lead = 'lead';
}

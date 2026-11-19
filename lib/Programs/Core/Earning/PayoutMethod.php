<?php

namespace Siren\Programs\Core\Earning;

/**
 * A way an org sends payable rewards on its own: an autofulfiller for a
 * currency. A currency with none is paid by the org directly, which the chart
 * says without a route.
 */
enum PayoutMethod: string
{
    case Stripe = 'stripe';
    case PayPal = 'paypal';
}

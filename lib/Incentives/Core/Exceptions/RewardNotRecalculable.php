<?php

namespace Siren\Incentives\Core\Exceptions;

use RuntimeException;

/**
 * A reward cannot be worked out again the way the sale decided it, so it is
 * left as it is.
 *
 * A resolver that cannot decide between the engagements a sale credited
 * reads the engagements as they are now. When it says the conversion no
 * longer wins, that says more about visits since the sale than about the
 * refund, so the reward is kept rather than rejected with nothing in its place.
 *
 * @see \Siren\Incentives\Service\Traits\WithRewardRecalculation
 */
final class RewardNotRecalculable extends RuntimeException
{
}

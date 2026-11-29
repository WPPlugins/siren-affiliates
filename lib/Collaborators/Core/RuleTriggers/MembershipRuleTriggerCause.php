<?php

namespace Siren\Collaborators\Core\RuleTriggers;

use Siren\Collaborators\Core\Enums\MembershipSource;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\RuleTriggers\Core\Models\RuleTriggerCause;

/**
 * Maps a membership's cause onto the shared rule trigger cause, for the
 * triggers that carry a membership change.
 *
 * Each source maps to the type of the same name at the cause's own depth, 0
 * when it has none. An enroller maps to a rule of the `enrollers` consumer,
 * with the enroller as the rule. `failed` only ever ends a hold, so no
 * announcement carries it, and it maps to `unknown`.
 */
final class MembershipRuleTriggerCause
{
    /**
     * The id the enroller consumer registers under
     * ({@see \Siren\Plus\Service\Enrollers\Consumers\EnrollOnRuleTriggers::getId()}).
     * Written out, since every build loads this class and only Plus, Pro and
     * Siren Cloud ship the consumer. A test holds the two equal.
     */
    public const ENROLLER_CONSUMER_ID = 'enrollers';

    public static function of(MembershipCause $cause): RuleTriggerCause
    {
        $depth = $cause->depth ?? 0;

        return match ($cause->source) {
            MembershipSource::Enroller => new RuleTriggerCause(RuleTriggerCause::RULE, $depth, self::ENROLLER_CONSUMER_ID, $cause->sourceId),
            MembershipSource::Person => new RuleTriggerCause(RuleTriggerCause::PERSON, $depth),
            MembershipSource::Form => new RuleTriggerCause(RuleTriggerCause::FORM, $depth),
            MembershipSource::Recipe => new RuleTriggerCause(RuleTriggerCause::RECIPE, $depth),
            MembershipSource::Migration => new RuleTriggerCause(RuleTriggerCause::MIGRATION, $depth),
            MembershipSource::Unknown, MembershipSource::Failed => new RuleTriggerCause(RuleTriggerCause::UNKNOWN, $depth),
        };
    }
}

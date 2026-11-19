<?php

namespace Siren\Programs\Core\Earning;

/**
 * One way to earn in one org: what she does, what it earns, how long it
 * counts and how the reward becomes payable.
 *
 * The projection the How you earn chart is drawn from. Every field is an enum,
 * a number or one of this folder's value objects, so a path can't carry a
 * program's name or description, a program id, or anything about another
 * collaborator (A164). `EarningPathTest` holds the constructor to that.
 */
final class EarningPath
{
    /**
     * @param EarningReward|null $reward Null when the program's rate isn't one Siren can put in words. The chart then says to ask the org.
     * @param int|null $windowSeconds How long the action stays hers for a later sale or lead, or null when it never ends.
     * @param EarningTeamSide|null $team Set when a cascade pays her for the action of someone else on her team (A328). Null for her own action.
     */
    public function __construct(
        public readonly EarningAction $action,
        public readonly ?EarningReward $reward,
        public readonly ?int $windowSeconds,
        public readonly EarningApproval $approval,
        public readonly ?EarningTeamSide $team = null,
    ) {
    }

    /** Two paths with the same key read the same on the chart, so it shows one. */
    public function key(): string
    {
        return (string) json_encode($this->toArray());
    }

    /**
     * @return array{action: string, reward: array<string, mixed>|null, windowSeconds: int|null, approval: string, team?: string}
     */
    public function toArray(): array
    {
        $path = [
            'action' => $this->action->value,
            'reward' => $this->reward?->toArray(),
            'windowSeconds' => $this->windowSeconds,
            'approval' => $this->approval->value,
        ];

        // Only a cascade path says which side of the team acts, so a path of her own reads as it always did.
        return $this->team === null ? $path : $path + ['team' => $this->team->value];
    }
}

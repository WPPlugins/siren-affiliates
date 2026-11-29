<?php

namespace Siren\WordPress\Core\Services;

use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Programs\Core\Services\MoneyFlipMembershipObserver;

/**
 * The money flip on the membership ledger of a WordPress site below Plus,
 * bound in place of {@see MoneyFlipMembershipObserver} by the WordPress
 * strategies initializer, which every WordPress edition lists.
 *
 * On the free edition and Essentials nothing hears a flip: the only
 * listener on WordPress is the role grant
 * (`GrantRoleWhenEarningMoney`), which only Plus and Pro ship, and there
 * every collaborator holds the role anyway. So each membership add would
 * write a sweep row and queue a task for nothing. This reads nothing, opens
 * no sweep and queues nothing, and the write goes through as it does with
 * no observer. Plus and Pro bind the observer back in
 * `BuyerEnrollersInitializer`, which they list after this one.
 */
final class WordPressKeepsNoMoneyFlips extends MoneyFlipMembershipObserver
{
    public function __construct()
    {
    }

    /** @inheritDoc */
    public function before(array $collaboratorIds, MembershipPlace $place): mixed
    {
        return null;
    }

    /** @inheritDoc */
    public function after(mixed $token, array $changedIds, MembershipPlace $place, MembershipCause $cause): void
    {
    }
}

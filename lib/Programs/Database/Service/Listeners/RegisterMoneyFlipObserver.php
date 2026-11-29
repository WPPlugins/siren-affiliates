<?php

namespace Siren\Programs\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\MembershipWriteObserverRegistryInitiated;
use Siren\Programs\Core\Services\MoneyFlipMembershipObserver;

/**
 * Puts the money flip on the membership ledger, once, so every path that
 * adds or removes a membership through the ledger raises or releases it
 * (AE-A54, packet S15-J1).
 *
 * Registered by the Programs database package, which binds the flip's
 * claims and sweeps, so every build that stores its own records has it. On
 * the free edition and Essentials nothing hears a flip, so the WordPress
 * strategies bind `WordPressKeepsNoMoneyFlips` in place of the observer,
 * which does nothing, and Plus and Pro bind the observer back. A site
 * connected to Siren Cloud keeps no claims, so it registers none, and the
 * flip is Siren Cloud's.
 *
 * @implements CanHandle<MembershipWriteObserverRegistryInitiated>
 */
class RegisterMoneyFlipObserver implements CanHandle
{
    public function __construct(
        protected MoneyFlipMembershipObserver $observer
    ) {
    }

    /**
     * @param MembershipWriteObserverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->add($this->observer);
    }
}

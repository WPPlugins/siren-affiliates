<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Auth;

use Siren\Vendor\PHPNomad\Auth\Interfaces\Action;
use Siren\Vendor\PHPNomad\Auth\Interfaces\User as UserInterface;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Adapters\ActionToCapabilityAdapter;
use WP_User;


class User implements UserInterface
{
    use WithSingleIntIdentity;

    protected WP_User $wpUser;

    public function __construct(WP_User $user)
    {
        $this->wpUser = $user;
    }

    public function getId(): int
    {
        return $this->wpUser->ID;
    }

    public function canDoAction(Action $action): bool
    {
        $adapter = new ActionToCapabilityAdapter();

        return $this->wpUser->has_cap($adapter->getCapability($action));
    }

    public function getEmail(): string
    {
        return $this->wpUser->user_email;
    }
}
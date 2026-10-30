<?php

namespace Siren\WordPress\Integration\Customers;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Commerce\Events\CustomerCreated;
use Siren\Commerce\Events\CustomerDeleted;
use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Events\CustomerUpdated;

/**
 * Binds WordPress's account hooks to the customer events, as any
 * integration binds its own hooks. Core names none of them.
 */
final class Initializer implements HasEventBindings, CanSetContainer
{
    use HasSettableContainer;

    /**
     * @return array<class-string, list<array{action: string, transformer: callable}>>
     */
    public function getEventBindings(): array
    {
        $accounts = fn(): AccountCustomerTransformers => $this->container->get(AccountCustomerTransformers::class);

        return [
            CustomerIdentified::class => [
                ['action' => 'wp_login', 'transformer' => fn($login, $user) => $accounts()->signedIn($login, $user)],
            ],
            CustomerCreated::class => [
                ['action' => 'user_register', 'transformer' => fn($userId) => $accounts()->registered($userId)],
            ],
            CustomerUpdated::class => [
                ['action' => 'profile_update', 'transformer' => fn($userId) => $accounts()->updated($userId)],
            ],
            CustomerDeleted::class => [
                ['action' => 'deleted_user', 'transformer' => fn($userId) => $accounts()->deleted($userId)],
            ],
        ];
    }
}

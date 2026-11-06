<?php

namespace Siren\WordPress\Integration\Customers;

use Siren\Commerce\Events\CustomerCreated;
use Siren\Commerce\Events\CustomerDeleted;
use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Events\CustomerUpdated;
use WP_User;

/**
 * WordPress accounts as customer events.
 *
 * - Signing in on a tracked visit identifies the shopper.
 * - Registering on a tracked visit makes an account Siren keeps.
 * - A profile change or a deletion reaches an account Siren already keeps.
 *
 * A sign-in or registration on an untracked visit raises nothing, so Siren
 * never copies the site's whole user list.
 */
class AccountCustomerTransformers implements \Siren\Customers\Core\Interfaces\AccountCustomerEvents
{
    public function __construct(protected WordPressCustomerFacts $facts)
    {
    }

    /**
     * @param mixed $login
     * @param mixed $user
     */
    public function signedIn($login, $user = null): ?CustomerIdentified
    {
        $user = $user instanceof WP_User ? $user : null;

        if ($user === null || (int) $user->ID <= 0) {
            return null;
        }

        $opportunityId = $this->facts->shopperOpportunity((int) $user->ID);

        return $opportunityId === null ? null : new CustomerIdentified($this->accountFact($user, $opportunityId));
    }

    /**
     * A purchase by a WordPress account, for store plugins whose buyers are
     * always accounts, such as LifterLMS and LearnDash. A purchase that
     * isn't on a tracked visit identifies no one.
     *
     * @param mixed $userId
     */
    public function purchased($userId): ?CustomerIdentified
    {
        $user = $this->user($userId);
        $opportunityId = $user === null ? null : $this->facts->shopperOpportunity((int) $user->ID);

        return $user === null || $opportunityId === null ? null : new CustomerIdentified($this->accountFact($user, $opportunityId), true);
    }

    /**
     * @param mixed $userId
     */
    public function registered($userId): ?CustomerCreated
    {
        $user = $this->user($userId);
        $opportunityId = $user === null ? null : $this->facts->shopperOpportunity(null);

        return $user === null || $opportunityId === null ? null : new CustomerCreated($this->accountFact($user, $opportunityId));
    }

    /**
     * @param mixed $userId
     */
    public function updated(mixed $userId): ?CustomerUpdated
    {
        $user = $this->user($userId);

        return $user === null ? null : new CustomerUpdated($this->accountFact($user, null));
    }

    /**
     * @param mixed $userId
     */
    public function deleted($userId): ?CustomerDeleted
    {
        $id = is_numeric($userId) ? (int) $userId : 0;

        return $id <= 0 ? null : new CustomerDeleted($this->facts->fact('wordpress', $id, null, null, null, null));
    }

    protected function accountFact(WP_User $user, ?int $opportunityId): \Siren\Commerce\Models\CustomerFact
    {
        return $this->facts->fact(
            'wordpress',
            (int) $user->ID,
            null,
            (string) $user->user_email,
            WordPressCustomerFacts::nameOf((string) get_user_meta((int) $user->ID, 'first_name', true), (string) get_user_meta((int) $user->ID, 'last_name', true), (string) $user->display_name),
            $opportunityId
        );
    }

    /**
     * @param mixed $userId
     */
    protected function user($userId): ?WP_User
    {
        $user = is_numeric($userId) ? get_userdata((int) $userId) : false;

        return $user instanceof WP_User && (int) $user->ID > 0 ? $user : null;
    }
}

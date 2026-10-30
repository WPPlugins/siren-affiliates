<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\SignupMembershipsOffering;

/**
 * The distributors and collaborator groups a signup form's settings may
 * offer. The distributor and group domains answer, each on its own plan
 * check, so the signup code needs neither domain and a plan without one
 * offers nothing.
 */
class SignupMembershipChoices
{
    public function __construct(protected EventStrategy $events)
    {
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function distributors(): array
    {
        return $this->offer()->getChoices(SignupMembershipsOffering::DISTRIBUTORS);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function groups(): array
    {
        return $this->offer()->getChoices(SignupMembershipsOffering::GROUPS);
    }

    protected function offer(): SignupMembershipsOffering
    {
        $offering = new SignupMembershipsOffering();
        $this->events->broadcast($offering);

        return $offering;
    }
}

<?php

namespace Siren\LMS\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

class Student implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    /**
     * @param int $id The student's user id on the platform.
     * @param string $userType The mapping type the id is linked under: `user`
     *        for the platform's own user, or `wordpress_user@property:<id>` on
     *        Siren Cloud for a connected site's WordPress user. See
     *        {@see \Siren\EventForwarding\Core\Services\ForwardedBinding::userType()}.
     */
    public function __construct(int $id, protected string $userType = 'user')
    {
        $this->id = $id;
    }

    /**
     * The mapping type the student's id is linked under.
     */
    public function getUserType(): string
    {
        return $this->userType;
    }
}

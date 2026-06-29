<?php

namespace Siren\LMS\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

class Student implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    public function __construct(int $id)
    {
        $this->id = $id;
    }
}
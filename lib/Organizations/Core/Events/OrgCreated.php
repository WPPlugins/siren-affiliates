<?php

namespace Siren\Organizations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Organizations\Core\Models\Org;

class OrgCreated implements Event
{
    protected Org $org;

    public function __construct(Org $org)
    {
        $this->org = $org;
    }

    public function getOrg(): Org
    {
        return $this->org;
    }

    public static function getId(): string
    {
        return 'org_created';
    }
}

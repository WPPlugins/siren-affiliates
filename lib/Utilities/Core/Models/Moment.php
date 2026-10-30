<?php

namespace Siren\Utilities\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A moment Siren has already announced, such as a payout being sent to one
 * collaborator, kept so the moment is announced once.
 *
 * The key names the moment and who it is for, the way an email job's key
 * names one email: `payout-sent:12:7`. The table holds each key once per
 * org.
 *
 * @see \Siren\Utilities\Core\Interfaces\MomentLedger
 */
final class Moment implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    public function __construct(
        int $id,
        protected string $momentKey,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getMomentKey(): string
    {
        return $this->momentKey;
    }
}

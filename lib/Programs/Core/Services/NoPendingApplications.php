<?php

namespace Siren\Programs\Core\Services;

use Siren\Programs\Core\Interfaces\PendingApplications;
use Siren\Programs\Core\Models\AppliedRecords;

/**
 * The editions without application forms record no application, so a
 * pending applicant applied to nothing beyond what is bound to her.
 */
final class NoPendingApplications implements PendingApplications
{
    public function appliedTo(int $collaboratorId): AppliedRecords
    {
        return new AppliedRecords();
    }
}

<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Programs\Core\Models\AppliedRecords;

/**
 * What a pending applicant applied to, in the current org.
 *
 * An application binds nothing until it is approved: the confirmation link
 * and the approval link carry the programs, and on Siren Cloud the
 * application form records them. So {@see CollaboratorMoneyReader::appliedForMoney()}
 * reads her open applications here, beside anything already bound to her.
 *
 * The editions without application forms bind
 * {@see \Siren\Programs\Core\Services\NoPendingApplications}, which names
 * nothing. Siren Cloud binds \Siren\SaaS\Collaborators\Money\CloudPendingApplications,
 * which reads her undecided application form submissions and what each form
 * enrolls an applicant in.
 *
 * Packet pkt/money-reader (the default) and pkt/money-applications (Siren Cloud's).
 */
interface PendingApplications
{
    /**
     * @throws DatastoreErrorException
     */
    public function appliedTo(int $collaboratorId): AppliedRecords;
}

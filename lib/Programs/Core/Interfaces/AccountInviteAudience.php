<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Which collaborators would get the account invite when they start being
 * paid money: those whose collaborator record in this org is not yet linked
 * to a Siren account. The editor's count covers only them (A299, decision 2),
 * because only they get the email.
 *
 * The editions without Siren accounts bind
 * {@see \Siren\Programs\Core\Services\NoAccountInvites}, which names nobody,
 * since nobody there gets the email. Siren Cloud binds
 * \Siren\SaaS\Collaborators\Money\UnlinkedCollaborators, which reads the
 * central mappings for this org.
 *
 * Packet pkt/money-preview.
 */
interface AccountInviteAudience
{
    /**
     * The ones among $collaboratorIds who have no Siren account yet.
     *
     * @param list<int> $collaboratorIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function withoutAccount(array $collaboratorIds): array;
}

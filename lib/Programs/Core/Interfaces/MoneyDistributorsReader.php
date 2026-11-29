<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Programs\Core\Models\MoneyAssumption;

/**
 * The distributor half of {@see CollaboratorMoneyReader}, kept behind an
 * interface because Lite ships the Programs domain and no distributors.
 * Lite binds {@see \Siren\Programs\Core\Services\NoMoneyDistributors}, which
 * holds none. Every edition that ships Distributions binds
 * \Siren\Distributions\Service\Services\DistributorMoney over it.
 *
 * The rules are the reader's: a distributor pays money when it is active or
 * paused (`inactive`) and its own `units` currency is monetary, whatever its
 * `scoresMoney`. Distributors reached directly and through a collaborator
 * group count alike (getAllEligibleDistributorIds()). Her own status is the
 * reader's to check, not this one's.
 *
 * Packet pkt/money-distributors.
 */
interface MoneyDistributorsReader
{
    /**
     * Whether she holds a distributor that pays money, leaving out the
     * distributor, or the one group binding to it, that $without names. An
     * assumption about a program leaves out nothing here.
     *
     * @throws DatastoreErrorException
     */
    public function holdsMoneyDistributor(int $collaboratorId, ?MoneyAssumption $without = null): bool;

    /**
     * Whether this distributor, as it stands, pays money. A missing one
     * answers no.
     *
     * @throws DatastoreErrorException
     */
    public function distributorPaysMoney(int $distributorId): bool;

    /**
     * The ids, lowest first, of the distributors she holds that pay money,
     * leaving out everything $without names. Each assumption leaves out its
     * distributor, or only its one group binding to it, and one about a
     * program leaves out nothing here. {@see \Siren\Programs\Core\Services\MoneyFlips}
     * reads it to leave out every open flip sweep's source at once, and to
     * name the first money distributor she holds.
     *
     * @param list<MoneyAssumption> $without
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function moneyDistributorIds(int $collaboratorId, array $without = []): array;

    /**
     * Up to $limit ids of the collaborators bound to this distributor directly,
     * above $afterId, in id order. {@see \Siren\Programs\Core\Services\MoneyFlips}
     * pages through them with $afterId.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function directMemberIds(int $distributorId, int $limit, int $afterId = 0): array;
}

<?php

namespace Siren\Customers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Models\OwnPurchaseAnswer;

/**
 * Tells which collaborators bought a sale themselves.
 *
 * A sale is a collaborator's own purchase when Siren holds one of these for
 * it (docs/architecture/enrollers-own-purchases.md, section 1):
 *
 * - The sale's customer holds the WordPress account the collaborator is
 *   mapped to, at the same store: their own account (`user`), a connected
 *   site's user (`wordpress_user@property:N`), or a folded buyer record's
 *   mark (`wpmig-folded-buyer`, plain or qualified).
 * - The sale's customer holds an identity whose email hash equals the
 *   collaborator's email hashed under the same key, an older key included.
 * - When the sale names no customer, its opportunity is mapped to the
 *   collaborator's account: their WordPress user, as a signed-in visit maps
 *   it, or a connected site's user, as Siren Cloud links it. Then the
 *   opportunity's customer decides as above.
 *
 * The sale's customer is the one linked to its transaction, and it decides
 * over anything the opportunity holds. A merged customer is followed to the
 * customer it was merged into.
 *
 * An opportunity keeps the first customer recorded on it
 * ({@see \Siren\Customers\Service\Services\CustomerRecorder::link()}), so
 * on a browser several people bought on, a sale that names nobody is judged
 * by whoever bought there first. That is the platform's rule for an
 * opportunity's customer, and this check follows it.
 *
 * Where Siren cannot tell, the answer is that nobody bought it, so everyone
 * on the sale counts as before: a sale and an opportunity that name nobody,
 * more than one account on an opportunity whose sale names none, a customer
 * whose identities match nobody, and a collaborator with no email and no
 * account.
 *
 * A failed read is not "nobody". It throws, and the caller decides what an
 * unknown answer means for its money.
 */
interface OwnPurchases
{
    /**
     * The collaborators among the given ones who bought the sale, in the
     * order given, each once.
     *
     * Each ask reads the sale again, so a long-lived process never answers
     * from what it read for an earlier task. A caller that asks about the
     * same sale for several programs passes every candidate it can in one
     * ask.
     *
     * A renewal never records a customer of its own, so a renewal is judged
     * by the sale it renews: pass the original sale's opportunity and
     * transaction. A null transaction is judged by the opportunity alone, as
     * a sale that names nobody is.
     *
     * @param int $opportunityId The sale's opportunity.
     * @param int|null $transactionId The sale's transaction, or null when it has none yet.
     * @param list<int> $collaboratorIds The collaborators who could earn on the sale.
     * @return list<int>
     * @throws DatastoreErrorException When a read the answer needs failed.
     */
    public function buyersAmong(int $opportunityId, ?int $transactionId, array $collaboratorIds): array;

    /**
     * {@see buyersAmong()}, with the store accounts the buyer holds, so a
     * second question about the same buyer reads only what it adds. It
     * reads exactly what {@see buyersAmong()} reads, and nothing when no
     * collaborator is given.
     *
     * @param int $opportunityId The sale's opportunity.
     * @param int|null $transactionId The sale's transaction, or null when it has none yet.
     * @param list<int> $collaboratorIds The collaborators who could earn on the sale.
     * @throws DatastoreErrorException When a read the answer needs failed.
     */
    public function answer(int $opportunityId, ?int $transactionId, array $collaboratorIds): OwnPurchaseAnswer;

    /**
     * Whether a collaborator who earns, active or on their way in, holds
     * one of the buyer's store accounts: mapped to it as their own
     * WordPress user or a connected site's user, or carrying a folded buyer
     * record's mark for it. A rejected, inactive or trashed collaborator
     * does not count.
     * One read, a second only when an account matches, and none when the
     * buyer holds no account.
     *
     * It matches by account only. Collaborators keep their email in plain
     * text and a customer keeps only its hash, so an email match would mean
     * hashing every collaborator's email under every key.
     *
     * @throws DatastoreErrorException When the read failed.
     */
    public function isHeldByACollaborator(OwnPurchaseAnswer $answer): bool;
}

<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Whether a collaborator, in the current org, holds anything that pays her
 * money. Alex, 2026-11-14 19:47: an org whose programs pay her no actual
 * money is not shown to her. Money is a monetary currency. Store credit and
 * points are not money.
 *
 * Every answer is for one org, the tenant the datastores already scope to.
 * Nothing here takes an org id, and nothing reads another org's records
 * (A-XORG). The WordPress Pro build loads it as well, so it depends on
 * nothing in Siren Cloud.
 *
 * The rules, the same for every method:
 *
 * - **Money** is a program or a distributor whose `units` currency has type
 *   `monetary`. Built-in ISO currencies (USD, EUR and the rest) are monetary.
 *   A custom currency is monetary only when its own `type` says so. Store
 *   credit is an internal currency (the Customer Rewards recipe makes
 *   `STORE_CREDIT` with type `internal`, and AutowireInternalCurrencyFulfiller
 *   pays it through the credit method), so it is not money, and neither are
 *   points. Nothing on a program marks store credit apart from its currency.
 * - **Empty units** read as the org's default currency, as the engine pays
 *   (CurrencyFromGroupIncentiveService). A code that names no currency the
 *   org knows is not money, since the engine pays nothing in it.
 * - **A distributor** counts by its own `units`, never by `scoresMoney`. A
 *   bonus distributor that scores points and pays in USD pays money. Counting
 *   distributors at all is the coordinator's reading of Alex's ruling, since
 *   a pool she shares in can pay her as a program does.
 * - **Program and distributor statuses.** `active` and paused (stored as
 *   `inactive`) count. `draft` has never been live and `deleted` is the
 *   trash, so neither counts. Notifications suppress sends from the same
 *   answer, so a paused program keeps a person's mail flowing.
 * - **How she holds them.** A direct binding and a collaborator group bound
 *   to the program or distributor count alike, through
 *   CollaboratorProgramsReader::eligiblePrograms() and
 *   getAllEligibleDistributorIds() (behind {@see MoneyDistributorsReader}).
 *   Binding rows carry no state.
 * - **Her own status.** Only an approved collaborator (`active`) holds
 *   anything. A pending application, a rejected one, a removed or deleted
 *   collaborator, an inactive one and an invited one answer no from
 *   {@see paysMoney()}. {@see appliedForMoney()} answers for a pending
 *   applicant instead, from what her open applications name
 *   ({@see PendingApplications}) and anything already bound to her.
 *
 * Each call is a handful of indexed reads, the same ones eligiblePrograms()
 * already makes, plus the org's custom currencies, which the record cache
 * holds. No answer is cached here: a caller that needs one kept, such as the
 * portal's marks, keeps it itself and says how it goes stale.
 *
 * @see docs/architecture/portal-money-orgs.md
 */
interface CollaboratorMoneyReader
{
    /**
     * Whether this collaborator, approved, holds at least one active or paused
     * program or distributor, directly or through a group, that pays in a
     * monetary currency.
     *
     * @throws DatastoreErrorException
     */
    public function paysMoney(int $collaboratorId): bool;

    /**
     * Whether this collaborator is a pending applicant (`pending`) and what
     * approving her would give her includes a program or distributor that
     * pays money: the programs, distributors and groups her open applications
     * name ({@see PendingApplications::appliedTo()}), and any already bound to
     * her. A group counts through the money programs and distributors bound to
     * it. Every other status answers no. The portal keeps her pending screen
     * from it, and the applied email's account setup link follows it.
     *
     * @throws DatastoreErrorException
     */
    public function appliedForMoney(int $collaboratorId): bool;

    /**
     * Whether this program, as it stands, pays money: active or paused, with
     * monetary units. A missing program answers no.
     *
     * @throws DatastoreErrorException
     */
    public function programPaysMoney(int $programId): bool;
}

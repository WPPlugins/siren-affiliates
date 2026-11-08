<?php

namespace Siren\Conversions\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Conversions\Core\Models\Conversion;

/**
 * Updates a batch of conversions to `complete` and broadcasts {@see ConversionApproved} per
 * record so listeners (notably {@see \Siren\Incentives\Core\Listeners\MarkObligationsAsApproved})
 * transition the obligation chain.
 *
 * One call is one approval action. The conversions it moves to `complete`
 * are then announced as one {@see \Siren\Conversions\Core\Events\RewardApproved}
 * per collaborator, so a bulk approval of fifty conversions for one
 * collaborator raises one.
 *
 * Differs from {@see ConversionRejectService} on error semantics: this service aborts the
 * batch on the first datastore error (the inner `setStatus` loop has no per-record try/catch),
 * while reject is per-record resilient. The two actions fronted by `ConversionBulkAction`
 * (`approve` and `reject` on `POST /conversions/bulk`) inherit that asymmetry today — approve
 * is "all or nothing," reject is "process what you can." Worth aligning on the next pass; not
 * changed here to avoid behavior drift on the approve path that's been shipped for releases.
 */
class ConversionApproveService
{
    /** The stored status of an approved conversion. */
    public const APPROVED = 'complete';

    protected ConversionDatastore $conversions;
    protected EventStrategy $event;
    protected RewardApprovedAnnouncer $rewards;

    public function __construct(ConversionDatastore $conversions, EventStrategy $event, RewardApprovedAnnouncer $rewards, protected ?CurrentMemberId $member = null)
    {
        $this->rewards = $rewards;
        $this->event = $event;
        $this->conversions = $conversions;
    }

    protected function setStatus(array $ids, string $status)
    {
        foreach ($ids as $id) {
            $this->conversions->update($id, ['status' => $status]);
        }
    }

    /**
     * Approves multiple conversions by marking them as complete and broadcasting approval events.
     *
     * A conversion that is approved already is left as it is: its status is
     * not written again and no {@see ConversionApproved} is broadcast for it.
     * Approving it again would tell every listener the conversion was just
     * approved, and the listener that makes its reward payable would act on
     * a reward that may already be paid.
     *
     * @param Conversion ...$conversions The conversion models to approve.
     * @return void
     * @see ConversionApproved
     */
    public function approveConversions(Conversion ...$conversions)
    {
        $this->approveAs(null, $conversions);
    }

    /**
     * Approves conversions a person asked to approve, and puts that member on
     * each {@see ConversionApproved} so the activity note names them. Used by
     * the REST actions only. A rule or the engine approving a conversion calls
     * {@see approveConversions()}, and its note reads "the system".
     *
     * @param Conversion ...$conversions The conversion models to approve.
     * @return void
     */
    public function approveConversionsByMember(Conversion ...$conversions)
    {
        $this->approveAs($this->member?->get(), $conversions);
    }

    /**
     * @param Conversion[] $conversions
     */
    private function approveAs(?int $actorId, array $conversions): void
    {
        $conversions = array_values(array_filter(
            $conversions,
            fn(Conversion $conversion) => $conversion->getStatus() !== self::APPROVED
        ));

        $ids = Arr::pluck($conversions, 'id');
        $this->setStatus($ids, self::APPROVED);

        $approved = [];

        foreach($conversions as $model) {
            /** @var Conversion $model */
            $model = $this->conversions->find($model->getId());
            $this->event->broadcast(new ConversionApproved($model, $actorId));
            $approved[] = $model;
        }

        // The rewards this action approved, once per collaborator.
        $this->rewards->announce($approved);
    }
}

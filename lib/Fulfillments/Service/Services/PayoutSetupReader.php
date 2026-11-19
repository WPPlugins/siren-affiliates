<?php

namespace Siren\Fulfillments\Service\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Interfaces\ChecksPayoutRecipient;
use Siren\Fulfillments\Core\Interfaces\FulfillmentMethod;
use Siren\Fulfillments\Core\Interfaces\FulfillmentMethodStorageService;
use Siren\Fulfillments\Core\Models\PayoutMethodSetup;
use Siren\Fulfillments\Core\Models\PayoutSetup;
use Siren\Users\Core\Exceptions\PlanUnreadableException;
use Siren\Users\Core\Interfaces\OrganizationPlanReader;
use Siren\Users\Core\Interfaces\RequiresCapability;
use Siren\Users\Service\Services\CapabilityService;

/**
 * The one answer to "can a collaborator be paid automatically here", for
 * every place that shows it: the "My organizations" table, the profile's payout cards
 * and a connected store's payout destinations.
 *
 * It reads the payout methods registered in the current org that need a
 * collaborator's destination ({@see ChecksPayoutRecipient}), the same set
 * {@see \Siren\Essentials\Service\Services\PayoutRecipientCheck} reads. For
 * each one:
 *
 * - offered: the org's plan grants the method's capability
 *   ({@see RequiresCapability}), read from {@see OrganizationPlanReader}, so
 *   the answer is the org's plan whoever is signed in. A collaborator's own
 *   session carries no plan on purpose, and must not make every method look
 *   left out.
 * - orgConnected: the org has connected the provider
 *   (FulfillmentMethod::isAvailable).
 * - hasDestination: only for a method that is offered and connected, and
 *   only from what Siren holds (ChecksPayoutRecipient::hasRecipient). No
 *   provider is called.
 *
 * Failures never become "not set up". A plan that cannot be read sets
 * `planReadable` false. A destination read that throws marks that method
 * unreadable. Each is logged at error level with the collaborator id when
 * there is one, the method id and the exception, and the read goes on. Each
 * such catch carries the inline comment that the Silent Failure Doctrine,
 * [Silent Failures — Fail Loud, No Exemptions (KB 592)](https://navigator.novatori.us/r/kb/592), asks for, in these words:
 *
 *     // Logged above. One method's unreadable destination must not hide
 *     // the others, so this method is marked unreadable and the row reads
 *     // Unknown instead of "not set up".
 *
 * and for the plan:
 *
 *     // Logged above. An unreadable plan must not read as "not offered",
 *     // so the setup is marked unreadable and every consumer shows Unknown.
 *
 * A method whose own availability check throws (FulfillmentMethod::isAvailable,
 * such as PayPal's credentials read) is not caught here. That failure is the
 * org's configuration, not one collaborator's data, so it reaches the caller:
 * the "My organizations" route and a store's payout destinations answer it
 * with their logged 500, and the profile's payout cards log it and show both
 * cards, as they do for an unreadable plan.
 *
 * Runs in the current tenant and never changes it.
 *
 * @see \Siren\Fulfillments\Core\Models\PayoutSetup
 */
class PayoutSetupReader
{
    public function __construct(
        protected FulfillmentMethodStorageService $methods,
        protected OrganizationPlanReader $plan,
        protected CapabilityService $capabilities,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Where each method stands in the current org, with no collaborator.
     * For the profile's payout cards and a store's payout destinations.
     */
    public function forOrg(): PayoutSetup
    {
        return $this->read(null);
    }

    /**
     * Where each method stands in the current org for one collaborator.
     *
     * @param int $collaboratorId A collaborator in the current org.
     */
    public function forCollaborator(int $collaboratorId): PayoutSetup
    {
        return $this->read($collaboratorId);
    }

    protected function read(?int $collaboratorId): PayoutSetup
    {
        $recipientMethods = $this->recipientMethods();

        try {
            $plan = $this->plan->currentPlan();
        } catch (PlanUnreadableException $e) {
            $this->logger->logException($e, 'The organization\'s plan could not be read for payout setup.', $this->context($collaboratorId));

            // Logged above. An unreadable plan must not read as "not offered",
            // so the setup is marked unreadable and every consumer shows Unknown.
            return new PayoutSetup(
                array_map(
                    static fn (FulfillmentMethod&ChecksPayoutRecipient $method): PayoutMethodSetup => new PayoutMethodSetup($method::getId(), false, false),
                    $recipientMethods
                ),
                false
            );
        }

        $entries = [];

        foreach ($recipientMethods as $method) {
            $offered = !$method instanceof RequiresCapability
                || $this->capabilities->grants($plan, $method->getRequiredCapability());

            // Asked of every method, offered or not. A failing check is the
            // org's configuration failing, and it reaches the caller whatever
            // the plan says.
            $connected = $method->isAvailable();

            $entries[] = $this->entry($method, $offered, $connected, $collaboratorId);
        }

        return new PayoutSetup($entries, true);
    }

    protected function entry(FulfillmentMethod&ChecksPayoutRecipient $method, bool $offered, bool $connected, ?int $collaboratorId): PayoutMethodSetup
    {
        $methodId = $method::getId();

        if ($collaboratorId === null || !$offered || !$connected) {
            return new PayoutMethodSetup($methodId, $offered, $connected);
        }

        try {
            return new PayoutMethodSetup($methodId, $offered, $connected, $method->hasRecipient($collaboratorId));
        } catch (\Exception $e) {
            $this->logger->logException($e, 'A collaborator\'s payout destination could not be read.', $this->context($collaboratorId) + ['methodId' => $methodId]);

            // Logged above. One method's unreadable destination must not hide
            // the others, so this method is marked unreadable and the row reads
            // Unknown instead of "not set up".
            return new PayoutMethodSetup($methodId, $offered, $connected, null, false);
        }
    }

    /**
     * The registered methods that need a collaborator's destination.
     *
     * @return list<FulfillmentMethod&ChecksPayoutRecipient>
     */
    protected function recipientMethods(): array
    {
        $found = [];

        foreach ($this->methods->getAll() as $method) {
            if ($method instanceof ChecksPayoutRecipient) {
                $found[] = $method;
            }
        }

        return $found;
    }

    /**
     * @return array<string, mixed>
     */
    protected function context(?int $collaboratorId): array
    {
        return $collaboratorId === null ? [] : ['collaboratorId' => $collaboratorId];
    }
}

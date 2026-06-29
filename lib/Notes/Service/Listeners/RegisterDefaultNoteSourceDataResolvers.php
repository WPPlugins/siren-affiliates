<?php

namespace Siren\Notes\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;

/**
 * Registers source-data resolvers for every non-tenant entity type — the set
 * present in every build (WordPress Lite/Essentials and SaaS alike).
 *
 * Org source data is SaaS-only and lives in
 * {@see \Siren\Organizations\Service\Listeners\RegisterOrgNoteSourceDataResolver}
 * so WordPress builds, which never load {@see \Siren\Organizations\Service\Initializer},
 * don't try to inject an OrgDatastore binding that doesn't exist.
 *
 * @see \Siren\Notes\Core\Registries\NoteSourceDataResolverRegistry
 */
class RegisterDefaultNoteSourceDataResolvers implements CanHandle
{
    public function __construct(
        protected CollaboratorDatastore $collaboratorDatastore,
        protected ObligationDatastore $obligationDatastore,
        protected ConversionDatastore $conversionDatastore,
        protected PayoutDatastore $payoutDatastore,
        protected FulfillmentDatastore $fulfillmentDatastore,
        protected EngagementDatastore $engagementDatastore,
        protected ProgramDatastore $programDatastore,
        protected TransactionDatastore $transactionDatastore,
        protected OpportunityDatastore $opportunityDatastore,
        protected DistributionDatastore $distributionDatastore,
        protected DistributorDatastore $distributorDatastore,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param NoteSourceDataResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addResolver('collaborator', fn(int $id) => $this->safely(fn() => $this->resolveCollaborator($id)));
        $event->addResolver('obligation', fn(int $id) => $this->safely(fn() => $this->resolveObligation($id)));
        $event->addResolver('conversion', fn(int $id) => $this->safely(fn() => $this->resolveConversion($id)));
        $event->addResolver('payout', fn(int $id) => $this->safely(fn() => $this->resolvePayout($id)));
        $event->addResolver('fulfillment', fn(int $id) => $this->safely(fn() => $this->resolveFulfillment($id)));
        $event->addResolver('engagement', fn(int $id) => $this->safely(fn() => $this->resolveEngagement($id)));
        $event->addResolver('program', fn(int $id) => $this->safely(fn() => $this->resolveProgram($id)));
        $event->addResolver('transaction', fn(int $id) => $this->safely(fn() => $this->resolveTransaction($id)));
        $event->addResolver('opportunity', fn(int $id) => $this->safely(fn() => $this->resolveOpportunity($id)));
        $event->addResolver('distribution', fn(int $id) => $this->safely(fn() => $this->resolveDistribution($id)));
        $event->addResolver('distributor', fn(int $id) => $this->safely(fn() => $this->resolveDistributor($id)));
    }

    /**
     * @param callable(): array<string, mixed> $resolver
     * @return array<string, mixed>
     */
    private function safely(callable $resolver): array
    {
        try {
            return $resolver();
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /**
     * @return array{collaboratorId: int, collaboratorName: string|null, collaboratorEmail: string|null}
     */
    protected function resolveCollaborator(int $id): array
    {
        /** @var \Siren\Collaborators\Core\Models\Collaborator $c */
        $c = $this->collaboratorDatastore->find($id);
        return [
            'collaboratorId' => $c->getId(),
            'collaboratorName' => $c->getFullName(),
            'collaboratorEmail' => $c->getEmail(),
        ];
    }

    /**
     * @return array{obligationId: int, obligationValue: int, obligationStatus: string}
     */
    protected function resolveObligation(int $id): array
    {
        /** @var \Siren\Obligations\Core\Models\Obligation $o */
        $o = $this->obligationDatastore->find($id);
        return [
            'obligationId' => $o->getId(),
            'obligationValue' => $o->getValue(),
            'obligationStatus' => $o->getStatus(),
        ];
    }

    /**
     * @return array{conversionId: int, conversionType: string, conversionStatus: string}
     */
    protected function resolveConversion(int $id): array
    {
        /** @var \Siren\Conversions\Core\Models\Conversion $c */
        $c = $this->conversionDatastore->find($id);
        return [
            'conversionId' => $c->getId(),
            'conversionType' => $c->getType(),
            'conversionStatus' => $c->getStatus(),
        ];
    }

    /**
     * @return array{payoutId: int, payoutValue: int, payoutStatus: string}
     */
    protected function resolvePayout(int $id): array
    {
        /** @var \Siren\Fulfillments\Core\Models\Payout $p */
        $p = $this->payoutDatastore->find($id);
        return [
            'payoutId' => $p->getId(),
            'payoutValue' => $p->getValue(),
            'payoutStatus' => $p->getStatus(),
        ];
    }

    /**
     * @return array{fulfillmentId: int, fulfillmentStatus: string}
     */
    protected function resolveFulfillment(int $id): array
    {
        /** @var \Siren\Fulfillments\Core\Models\Fulfillment $f */
        $f = $this->fulfillmentDatastore->find($id);
        return [
            'fulfillmentId' => $f->getId(),
            'fulfillmentStatus' => $f->getStatus(),
        ];
    }

    /**
     * @return array{engagementId: int, engagementScore: int}
     */
    protected function resolveEngagement(int $id): array
    {
        /** @var \Siren\Engagements\Core\Models\Engagement $e */
        $e = $this->engagementDatastore->find($id);
        return [
            'engagementId' => $e->getId(),
            'engagementScore' => $e->getScore(),
        ];
    }

    /**
     * @return array{programId: int, programName: string}
     */
    protected function resolveProgram(int $id): array
    {
        /** @var \Siren\Programs\Core\Models\Program $p */
        $p = $this->programDatastore->find($id);
        return [
            'programId' => $p->getId(),
            'programName' => $p->getName(),
        ];
    }

    /**
     * @return array{transactionId: int, transactionStatus: string}
     */
    protected function resolveTransaction(int $id): array
    {
        /** @var \Siren\Transactions\Core\Models\Transaction $t */
        $t = $this->transactionDatastore->find($id);
        return [
            'transactionId' => $t->getId(),
            'transactionStatus' => $t->getStatus(),
        ];
    }

    /**
     * @return array{opportunityId: int, opportunityStatus: string}
     */
    protected function resolveOpportunity(int $id): array
    {
        /** @var \Siren\Opportunities\Core\Models\Opportunity $o */
        $o = $this->opportunityDatastore->find($id);
        return [
            'opportunityId' => $o->getId(),
            'opportunityStatus' => $o->getStatus(),
        ];
    }

    /**
     * @return array{distributionId: int, distributionValue: int, distributionStatus: string}
     */
    protected function resolveDistribution(int $id): array
    {
        /** @var \Siren\Distributions\Core\Models\Distribution $d */
        $d = $this->distributionDatastore->find($id);
        return [
            'distributionId' => $d->getId(),
            'distributionValue' => $d->getValue(),
            'distributionStatus' => $d->getStatus(),
        ];
    }

    /**
     * @return array{distributorId: int, distributorName: string, distributorStatus: string}
     */
    protected function resolveDistributor(int $id): array
    {
        /** @var \Siren\Distributions\Core\Models\Distributor $d */
        $d = $this->distributorDatastore->find($id);
        return [
            'distributorId' => $d->getId(),
            'distributorName' => $d->getName(),
            'distributorStatus' => $d->getStatus(),
        ];
    }
}

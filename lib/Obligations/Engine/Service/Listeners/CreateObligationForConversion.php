<?php

namespace Siren\Obligations\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Incentives\Core\Interfaces\Incentive;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * @extends CanHandle<ConversionsAwarded>
 */
class CreateObligationForConversion implements CanHandle
{
    protected LoggerStrategy $logger;
    protected ObligationDatastore $obligationDatastore;
    protected EngagementDatastore $engagements;
    protected ProgramDatastore $programs;
    protected IncentiveResolverStorageService $resolvers;
    protected IncentiveStorageService $incentives;
    protected TransactionDatastore $transactions;

    public function __construct(
        ObligationDatastore        $obligationDatastore,
        EngagementDatastore        $engagements,
        ProgramDatastore           $programs,
        IncentiveResolverStorageService $resolvers,
        IncentiveStorageService    $incentives,
        TransactionDatastore       $transactions,
        LoggerStrategy             $logger
    )
    {
        $this->obligationDatastore = $obligationDatastore;
        $this->logger = $logger;
        $this->engagements = $engagements;
        $this->programs = $programs;
        $this->resolvers = $resolvers;
        $this->incentives = $incentives;
        $this->transactions = $transactions;
    }

    protected function getEngagement(int $id): ?Engagement
    {
        try {
            /** @var Engagement $engagement */
            $engagement =  $this->engagements->find($id);
        }catch(RecordNotFoundException $e){
            $engagement = null;
        }catch(DatastoreErrorException $e){
            $this->logger->logException($e);
            $engagement = null;
        }
        
        return $engagement;
    }

    protected function getTransaction(?int $id): ?Transaction
    {
        if(!$id){
            return null;
        }
        try {
            /** @var Transaction $transaction */
            $transaction =  $this->transactions->find($id);
        }catch(RecordNotFoundException $e){
            $transaction = null;
        }catch(DatastoreErrorException $e){
            $this->logger->logException($e);
            $transaction = null;
        }
        
        return $transaction;
    }

    protected function getProgram(int $id): ?Program
    {
        // FIXME: THE CODEBASE IS LITTERED WITH THIS TRY CATCH BLOCK. MAYBE REFACTOR TO USE A TRAIT OR SOMETHING?
        try {
            /** @var Program $program */
            $program =  $this->programs->find($id);
        }catch(RecordNotFoundException $e){
            $program = null;
        }catch(DatastoreErrorException $e){
            $this->logger->logException($e);
            $program = null;
        }
        
        return $program;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if(!$event instanceof ConversionsAwarded){
            return;
        }
        $program = $event->getProgram();

        /** @var IncentiveResolver $resolver */
        $resolver = $this->resolvers->get($program->getIncentiveResolverType());

        /** @var Incentive $incentive */
        $incentive = $this->incentives->get($program->getIncentiveType());

        if(null === $resolver || null === $incentive){
            return;
        }

        foreach($event->getConversions() as $conversion){
            $engagement = $this->getEngagement($conversion->getEngagementId());

            if(null === $engagement || $conversion->getStatus() === 'approved' || !is_null($conversion->getObligationId())){
                continue;
            }

            /** @var Transaction $transaction */
            $transaction = $this->getTransaction($conversion->getTransactionId());
            // The incentive-driven create path delegates to
            // ObligationFromTransactionService, which is now responsible for
            // broadcasting ObligationIssued at the create site (so direct
            // callers — not just this listener — also light up the canonical
            // event).
            $incentive->maybeCreateObligation($conversion, $transaction, $resolver);
        }
    }
}
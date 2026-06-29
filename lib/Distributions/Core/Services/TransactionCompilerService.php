<?php

namespace Siren\Distributions\Core\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Programs\Core\Models\ProgramTransactionCompiler;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Distributions\Core\Models\DistributionTransactionCompiler;
use Siren\Incentives\Core\Events\TransactionFilterRegistryInitiated;
use Siren\Incentives\Core\Interfaces\TransactionDetailFilterStrategy;
use Siren\Incentives\Service\Registries\TransactionCompilerRegistry;
use Siren\Transactions\Core\Models\TransactionDetail;

class TransactionCompilerService
{
    protected InstanceProvider $instanceProvider;
    protected EventStrategy $event;
    protected ?TransactionCompilerRegistry $registry = null;

    public function __construct(InstanceProvider $instanceProvider, EventStrategy $event)
    {
        $this->event = $event;
        $this->instanceProvider = $instanceProvider;
    }

    /**
     * @param string $compiler
     * @return ?TransactionDetailFilterStrategy
     */
    protected function getCompiler(string $compiler): ?TransactionDetailFilterStrategy
    {
        return $this->getRegistry()->get($compiler);
    }

    /**
     * Retrieves all registered transaction detail filter strategies from the registry.
     *
     * @return TransactionDetailFilterStrategy[] An array of all registered filter strategies.
     */
    public function getAll(): array
    {
        return $this->getRegistry()->getAll();
    }

    protected function getRegistry()
    {
        if(!$this->registry) {
            $this->registry = new TransactionCompilerRegistry();
            $this->event->broadcast(new TransactionFilterRegistryInitiated($this->registry, $this->instanceProvider));
        }

        return $this->registry;
    }

    /**
     * @param TransactionDetail[] $inputTransactionDetails
     * @param ProgramTransactionCompiler|DistributionTransactionCompiler[] $compilers
     * @param int $distributionId
     * @return TransactionDetail[]
     */
    public function compileTransactionDetailsForDistribution(array $inputTransactionDetails, array $compilers, int $distributionId): array
    {
        $acc = [];

        foreach($compilers as $model){
            $compiler = $this->getCompiler($model->getTransactionCompiler());

            if($compiler){
                foreach($inputTransactionDetails as $key => $inputTransactionDetail){
                    if($compiler->shouldIncludeTransactionDetailForDistributor($inputTransactionDetail, $distributionId)){
                        $acc[] = $inputTransactionDetail;
                        unset($inputTransactionDetails[$key]);
                    }
                }
            }
        }

        return $acc;
    }

    /**
     * Compiles and filters transaction details for a specific program by applying registered compiler strategies.
     *
     * @param TransactionDetail[] $inputTransactionDetails The full set of transaction details to filter.
     * @param ProgramTransactionCompiler[]|DistributionTransactionCompiler[] $compilers The compiler models to apply.
     * @param int $programId The program ID for filtering.
     * @param Conversion $conversion The conversion context for filtering decisions.
     * @return TransactionDetail[] The filtered array of transaction details applicable to the program.
     */
    public function compileTransactionDetailsForProgram(array $inputTransactionDetails, array $compilers, int $programId, Conversion $conversion): array
    {
        $acc = [];

        foreach($compilers as $model){
            $compiler = $this->getCompiler($model->getTransactionCompiler());

            if($compiler){
                foreach($inputTransactionDetails as $key => $inputTransactionDetail){
                    if($compiler->shouldIncludeTransactionDetailForProgram($inputTransactionDetail, $programId, $conversion)){
                        $acc[] = $inputTransactionDetail;
                        unset($inputTransactionDetails[$key]);
                    }
                }
            }
        }

        return $acc;
    }
}

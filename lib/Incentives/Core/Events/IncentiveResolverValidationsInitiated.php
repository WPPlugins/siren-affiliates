<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;

class IncentiveResolverValidationsInitiated implements Event
{
    protected ValidationSet $validationSet;
    protected string $incentiveType;
    protected array $validations;
    protected string $actionType;

    /**
     * @param string $incentiveResolverType
     * @param string&ActionTypes::* $actionType
     */
    public function __construct(string $incentiveResolverType, string $actionType)
    {
        $this->actionType = $actionType;
    	$this->incentiveType = $incentiveResolverType;
        $this->validations = [];
    }

    public function getActionType(): string
    {
        return $this->actionType;
    }

    public function getIncentiveType(): string
    {
        return $this->incentiveType;
    }

    /**
     * @return ValidationSet[]
     */
    public function getValidations(): array
    {
        return $this->validations;
    }

    /**
     * Registers a validation set for a specific parameter in the incentive resolver configuration.
     *
     * @param string $param The parameter name to associate with the validation set.
     * @param ValidationSet $validationSet The validation rules to apply to this parameter.
     * @return $this Returns this instance for method chaining.
     * @see ValidationSet
     */
    public function addValidationSet(string $param, ValidationSet $validationSet)
    {
        $this->validations['incentiveResolverTypeArgs.' . $param] = $validationSet;

        return $this;
    }

    public static function getId(): string
    {
        return 'incentive_resolver_rest_validations_registry_initiated';
    }
}
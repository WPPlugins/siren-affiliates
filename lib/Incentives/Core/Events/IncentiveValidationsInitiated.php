<?php

namespace Siren\Incentives\Core\Events;

use Closure;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;

class IncentiveValidationsInitiated implements Event
{
    protected ValidationSet $validationSet;
    protected string $incentiveType;
    protected array $validations;
    protected string $actionType;

    /**
     * @param string $incentiveType
     * @param string&ActionTypes::* $actionType
     */
    public function __construct(string $incentiveType, string $actionType)
    {
        $this->actionType = $actionType;
    	$this->incentiveType = $incentiveType;
        $this->validations = [];
    }

    /**
     * @return string&ActionTypes::*
     */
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
     * Registers a validation set for a specific incentive parameter under the 'incentiveTypeArgs' namespace.
     *
     * @param string $param The name of the incentive parameter to validate.
     * @param ValidationSet $validationSet The validation rules to apply to the parameter.
     * @return $this
     * @see IncentiveValidationsInitiated::getValidations()
     */
    public function addValidationSet(string $param, ValidationSet $validationSet)
    {
        $this->validations['incentiveTypeArgs.' . $param] = $validationSet;

        return $this;
    }

    public static function getId(): string
    {
        return 'incentive_rest_validations_registry_initiated';
    }
}
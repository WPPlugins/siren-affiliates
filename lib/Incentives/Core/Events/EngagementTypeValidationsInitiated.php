<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;

class EngagementTypeValidationsInitiated implements Event
{
    protected ValidationSet $validationSet;
    protected array $engagementTypes;
    protected array $validations;
    protected string $actionType;

    /**
     * @param array $engagementTypes
     * @param string&ActionTypes::* $actionType
     */
    public function __construct(array $engagementTypes, string $actionType)
    {
        $this->actionType = $actionType;
        $this->engagementTypes = $engagementTypes;
        $this->validations = [];
    }

    public function getActionType(): string
    {
        return $this->actionType;
    }

    public function getEngagementTypes(): array
    {
        return $this->engagementTypes;
    }

    /**
     * Returns the validation sets registered for engagement type parameters.
     *
     * @return ValidationSet[]
     */
    public function getValidations(): array
    {
        return $this->validations;
    }

    public function hasEngagementType(string $engagementType): bool
    {
        return isset($this->engagementTypes[$engagementType]);
    }

    /**
     * Registers a validation set for a specific engagement type parameter under the 'engagementTypes' namespace.
     *
     * @param string $engagementType The engagement type identifier for which the validation applies.
     * @param string $param The name of the parameter to validate.
     * @param ValidationSet $validationSet The validation rules to apply to the parameter.
     * @return $this
     * @see EngagementTypeValidationsInitiated::getValidations()
     */
    public function addValidationSet(string $engagementType, string $param, ValidationSet $validationSet)
    {
        $this->validations["engagementTypes.$engagementType.$param"] = $validationSet;

        return $this;
    }

    public static function getId(): string
    {
        return 'engagement_type_rest_validations_registry_initiated';
    }
}
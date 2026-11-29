<?php

namespace Siren\Recipes\Service\Adapters;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Recipes\Core\Models\Builders\RecipePayloadBuilder;
use Siren\Recipes\Core\Models\RecipePayload;

/**
 * Converts a raw JSON array into a RecipePayload value object.
 *
 * Bridges the gap between raw request data and the strongly-typed RecipePayload model
 * used by the recipe application pipeline.
 *
 * @see \Siren\Recipes\Core\Models\RecipePayload
 * @see \Siren\Recipes\Core\Models\Builders\RecipePayloadBuilder
 */
class RecipePayloadAdapter
{
    /**
     * Convert a raw recipe array (from JSON decode) into a RecipePayload.
     *
     * @param array $data The raw recipe array from a decoded JSON request
     * @return RecipePayload The constructed payload value object
     */
    public function fromArray(array $data): RecipePayload
    {
        $builder = new RecipePayloadBuilder();

        $builder->setName(Arr::get($data, 'name', ''));
        $builder->setDescription(Arr::get($data, 'description', ''));
        $builder->setVersion((int) Arr::get($data, 'version', 1));

        $recipeId = Arr::get($data, 'recipeId');
        if ($recipeId !== null) {
            $builder->setRecipeId((string) $recipeId);
        }

        $programs = Arr::get($data, 'programs', []);
        if (is_array($programs)) {
            foreach ($programs as $key => $programData) {
                $builder->addProgram((string) $key, $programData);
            }
        }

        $programGroups = Arr::get($data, 'programGroups', []);
        if (is_array($programGroups)) {
            foreach ($programGroups as $key => $groupData) {
                $builder->addProgramGroup((string) $key, $groupData);
            }
        }

        $distributors = Arr::get($data, 'distributors', []);
        if (is_array($distributors)) {
            foreach ($distributors as $key => $distributorData) {
                $builder->addDistributor((string) $key, $distributorData);
            }
        }

        $collaboratorGroups = $data['collaboratorGroups'] ?? [];
        if (is_array($collaboratorGroups)) {
            foreach ($collaboratorGroups as $key => $groupData) {
                $builder->addCollaboratorGroup((string) $key, $groupData);
            }
        }

        $collaborators = $data['collaborators'] ?? [];
        if (is_array($collaborators)) {
            foreach ($collaborators as $key => $collaboratorData) {
                $builder->addCollaborator((string) $key, $collaboratorData);
            }
        }

        $mappings = $data['mappings'] ?? [];
        if (is_array($mappings)) {
            foreach ($mappings as $mapping) {
                if (is_array($mapping)) {
                    $builder->addMapping($mapping);
                }
            }
        }

        $tracking = $data['tracking'] ?? [];
        if (is_array($tracking)) {
            $builder->setTracking($tracking);
        }

        $commerce = $data['commerce'] ?? [];
        if (is_array($commerce)) {
            $builder->setCommerce($commerce);
        }

        $currencies = Arr::get($data, 'currencies', []);
        if (is_array($currencies)) {
            foreach ($currencies as $key => $currencyData) {
                $builder->addCurrency((string) $key, $currencyData);
            }
        }

        $autofulfillers = Arr::get($data, 'autofulfillers', []);
        if (is_array($autofulfillers)) {
            foreach ($autofulfillers as $key => $autofulfillerData) {
                $builder->addAutofulfiller((string) $key, $autofulfillerData);
            }
        }

        $notifications = $data['notifications'] ?? [];
        if (is_array($notifications)) {
            foreach ($notifications as $key => $notificationData) {
                if (is_array($notificationData)) {
                    $builder->addNotification((string) $key, $notificationData);
                }
            }
        }

        $customEvents = $data['customEvents'] ?? [];
        if (is_array($customEvents)) {
            foreach ($customEvents as $key => $customEventData) {
                if (is_array($customEventData)) {
                    $builder->addCustomEvent((string) $key, $customEventData);
                }
            }
        }

        $variables = $data['variables'] ?? [];
        if (is_array($variables)) {
            foreach ($variables as $key => $variableData) {
                if (is_array($variableData)) {
                    $builder->addVariable((string) $key, $variableData);
                }
            }
        }

        $products = $data['products'] ?? [];
        if (is_array($products)) {
            foreach ($products as $key => $productData) {
                if (is_array($productData)) {
                    $builder->addProduct((string) $key, $productData);
                }
            }
        }

        $conditionSets = $data['conditionSets'] ?? [];
        if (is_array($conditionSets)) {
            foreach ($conditionSets as $key => $setData) {
                if (is_array($setData)) {
                    $builder->addConditionSet((string) $key, $setData);
                }
            }
        }

        $enrollers = $data['enrollers'] ?? [];
        if (is_array($enrollers)) {
            foreach ($enrollers as $key => $enrollerData) {
                if (is_array($enrollerData)) {
                    $builder->addEnroller((string) $key, $enrollerData);
                }
            }
        }

        return $builder->build();
    }
}

<?php

namespace Siren\WordPress\Extensions\GravityForms\Adapters;

use Siren\Commerce\Interfaces\CurrencyProviderService;
use Gravity_Forms\Gravity_Forms\Orders\Factories\GF_Order_Factory;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Commerce\Adapters\StringToIntPriceAdapter;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;
use Siren\WordPress\Extensions\GravityForms\Adapters\GravityFormsFieldIdAdapter;

class EntryToTransactionDetailsAdapter
{
    protected FloatToIntPriceAdapter $floatPriceAdapter;
    /** Resolves the store currency's definition, which the prices are stored through. */
    protected CurrencyProviderService $currencies;
    protected StringToIntPriceAdapter $stringPriceAdapter;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected GravityFormsFieldIdAdapter $fieldIdAdapter;

    public function __construct(
        FloatToIntPriceAdapter  $floatPriceAdapter,
        StringToIntPriceAdapter $stringPriceAdapter,
        MappingDatastore        $mappings,
        GravityFormsFieldIdAdapter $fieldIdAdapter,
        LoggerStrategy          $logger,
        CurrencyProviderService $currencies
    )
    {
        $this->mappings = $mappings;
        $this->floatPriceAdapter = $floatPriceAdapter;
        $this->stringPriceAdapter = $stringPriceAdapter;
        $this->fieldIdAdapter = $fieldIdAdapter;
        $this->logger = $logger;
        $this->currencies = $currencies;
    }

    /**
     * Prepare transaction details array from a Gravity Forms entry.
     *
     * @param array $entry The Gravity Forms entry array.
     * @param array $form The Gravity Forms form array.
     *
     * @return array
     */
    public function toArray(array $entry, array $form): array
    {
        $result = [];
        $currency = Arr::get($entry, 'currency', 'USD');
        $formId = Arr::get($form, 'id');

        // Use Gravity Forms' Order Factory to get structured order data
        if (class_exists('Gravity_Forms\Gravity_Forms\Orders\Factories\GF_Order_Factory')) {
            $order = GF_Order_Factory::create_from_entry($form, $entry);

            if ($order) {
                // Get all items from the order
                $items = $order->get_items();

                foreach ($items as $item) {
                    $itemData = $this->mapOrderItemToTransactionDetail($item, $formId, $currency);
                    if ($itemData) {
                        $result[] = $itemData;
                    }
                }

                return $result;
            }
        }

        return [];
    }

    /**
     * Map a Gravity Forms order item to a Siren transaction detail.
     *
     * @param \Gravity_Forms\Gravity_Forms\Orders\Items\GF_Order_Item $item
     * @param int|string $formId The form ID
     * @param string $currency
     *
     * @return array|null
     */
    protected function mapOrderItemToTransactionDetail($item, $formId, string $currency): ?array
    {
        $itemType = $this->mapGravityFormsTypeToSirenType($item);
        $price = $item->price ?? 0;
        $quantity = $item->quantity ?? 1;

        // Stored through the definition of the currency the entry was paid in.
        $definition = $this->currencies->resolveCurrency($currency);

        $priceInCents = is_string($price)
            ? $this->stringPriceAdapter->toInt($price, $definition)
            : $this->floatPriceAdapter->toInt($price, $definition);

        $externalId = $this->fieldIdAdapter->toString($formId, $item->get_id());

        $detail = [
            'name' => $item->name ?? '',
            'description' => $item->name ?? '',
            'type' => $itemType,
            'value' => $priceInCents,
            'quantity' => $quantity,
            'units' => $currency,
            'externalId' => $externalId,
        ];

        // Add product-specific attributes
        if ($itemType === 'product') {
            $detail['attributes'] = [
                'collaborators' => $this->getFormFieldCollaborators($externalId)
            ];
        }

        return $detail;
    }

    /**
     * Map Gravity Forms item type to Siren transaction type.
     *
     * @param \Gravity_Forms\Gravity_Forms\Orders\Items\GF_Order_Item $item
     *
     * @return string
     */
    protected function mapGravityFormsTypeToSirenType($item): string
    {
        // Gravity Forms uses boolean flags to identify item types, not type strings
        if ($item->is_shipping) {
            return 'shipping';
        }
        
        if ($item->is_discount) {
            return 'discount';
        }
        
        // Default to product for regular items, fee for unknown types
        return 'product';
    }

    /**
     * Gets the collaborators mapped to a specific form field.
     *
     * @param string $compositeId
     *
     * @return array
     */
    protected function getFormFieldCollaborators($compositeId): array
    {
        try {
            return Arr::pluck($this->mappings->andWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $compositeId],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ['column' => 'externalType', 'operator' => '=', 'value' => 'gf_product'],
            ]), 'localId');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }
    }
}

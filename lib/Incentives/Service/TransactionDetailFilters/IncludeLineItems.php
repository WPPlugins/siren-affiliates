<?php

namespace Siren\Incentives\Service\TransactionDetailFilters;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailFilterStrategy;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Translations\Core\Services\TranslationService;

class IncludeLineItems implements TransactionDetailFilterStrategy
{
  protected TransactionDetailProductCategoryDatastore   $categories;
  protected ProgramTransactionDetailProductSkuDatastore $programSkus;
  protected TransactionDetailAttributeDatastore         $attributes;
  protected EngagementDatastore                         $engagements;
  protected LoggerStrategy                              $logger;
  protected TransactionDetailLineItemTypesDatastore      $lineItemTypes;
  protected TransactionDetailMustBeOwnerSettingDatastore $requireOwnershipDatastore;
  protected TranslationService                           $translator;

  public function __construct(
    TransactionDetailProductCategoryDatastore    $categories,
    ProgramTransactionDetailProductSkuDatastore  $programSkus,
    TransactionDetailLineItemTypesDatastore      $lineItemTypes,
    TransactionDetailMustBeOwnerSettingDatastore $requiresOwnershipDatastore,
    TransactionDetailAttributeDatastore          $detailAttributes,
    EngagementDatastore                          $engagements,
    LoggerStrategy                               $logger,
    TranslationService                           $translator
  ) {
    $this->logger = $logger;
    $this->programSkus = $programSkus;
    $this->engagements = $engagements;
    $this->categories = $categories;
    $this->lineItemTypes = $lineItemTypes;
    $this->attributes = $detailAttributes;
    $this->requireOwnershipDatastore = $requiresOwnershipDatastore;
    $this->translator = $translator;
  }

  /**
   * Returns true if the product has all the provided categories.
   *
   * @param TransactionDetail $detail
   * @param array             $categories
   *
   * @return bool
   */
  protected function productHasAllCategories(TransactionDetail $detail, array $categories) : bool
  {
    try {
      $stored = json_decode($this->attributes->getAttributeValue($detail->getId(), 'categories', "null"), true);
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return false;
    }

    if (is_null($stored)) {
      return false;
    }

    return count(Arr::intersect($stored, $categories)) === count($categories);
  }

  /**
   * Returns true if the product sku matches the provided skus.
   *
   * @param TransactionDetail $detail
   * @param array             $skus
   *
   * @return bool
   */
  protected function productHasSku(TransactionDetail $detail, array $skus) : bool
  {
    try {
      $sku = $this->attributes->getAttributeValue($detail->getId(), 'sku');
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return false;
    }

    if (is_null($sku)) {
      return false;
    }

    return in_array($sku, $skus);
  }

  /**
   * Returns true if the product is owned by any of the provided collaborators.
   *
   * @param Conversion $conversion
   * @param array      $owners
   *
   * @return bool
   */
  protected function productIsCollaboratorOwned(Conversion $conversion, array $owners) : bool
  {
    try {
      /** @var Engagement $engagement */
      $engagement = $this->engagements->find($conversion->getEngagementId());
    } catch (RecordNotFoundException $e) {
      return false;
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
    }

    $collaboratorId = $engagement->getCollaboratorId();

    return in_array($collaboratorId, $owners);
  }

  protected function isValidDetail(TransactionDetail $detail, int $itemId, string $type): bool
  {
    // First, validate line item types
    $types = $this->lineItemTypes->getLineItemTypes($itemId, $type);

      if (!in_array($detail->getType(), $types)) {
        return false;
      }

    //Then, validate categories.
    $categories = $this->categories->getProductCategories($itemId, $type);

    if (! is_null($categories)) {
      if (! $this->productHasAllCategories($detail, $categories)) {
        return false;
      }
    }

    //Validate product skus.
    $skus = $this->programSkus->getProductSkus($itemId, $type);

    if(!is_null($skus)){
      if (! $this->productHasSku($detail, $skus)) {
        return false;
      }
    }

    return true;
  }

  protected function requiresOwnership(int $id, $type): bool
  {
    return $this->requireOwnershipDatastore->getRequiresOwnership($id, $type);
  }

  /**
   * @inheritDoc
   */
  public function shouldIncludeTransactionDetailForProgram(TransactionDetail $detail, int $programId, Conversion $conversion) : bool
  {

    if($this->requiresOwnership($programId, 'program')) {
      $owners = json_decode($this->attributes->getAttributeValue($detail->getId(), 'collaborators', "null"), true);

      if(is_null($owners)) {
          return false;
      }

        if (! $this->productIsCollaboratorOwned($conversion, $owners)) {
          return false;
        }
    }

    return $this->isValidDetail($detail, $programId, 'program');
  }

  public function getName() : string
  {
    return $this->translator->translate('Line Items');
  }

  public function getDescription(): string
  {
    return $this->translator->translate('Calculate commissions from product line items.');
  }

  public static function getId() : string
  {
    return 'includeLineItems';
  }

  public function shouldIncludeTransactionDetailForDistributor(TransactionDetail $detail, int $distributionId) : bool
  {
    return $this->isValidDetail($detail, $distributionId, 'distribution');
  }
}
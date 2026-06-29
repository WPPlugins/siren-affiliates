<?php

namespace Siren\Incentives\Service\TransactionDetailFilters;

use Siren\Conversions\Core\Models\Conversion;
use Siren\Incentives\Core\Interfaces\TransactionDetailFilterStrategy;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Translations\Core\Services\TranslationService;

class IncludeDiscounts implements TransactionDetailFilterStrategy
{
  protected TranslationService $translator;

  public function __construct(TranslationService $translator)
  {
    $this->translator = $translator;
  }

  public function shouldIncludeTransactionDetailForProgram(TransactionDetail $detail, int $programId, Conversion $conversion) : bool
  {
    return $detail->getType() === 'discount';
  }


  public static function getId(): string
  {
    return 'includeDiscounts';
  }

  public function getName() : string
  {
    return $this->translator->translate('Discounts');
  }

  public function getDescription(): string
  {
    return $this->translator->translate('Subtract discount amounts from the commission calculation.');
  }

  public function shouldIncludeTransactionDetailForDistributor(TransactionDetail $detail, int $distributionId) : bool
  {
    return $detail->getType() === 'discount';
  }
}
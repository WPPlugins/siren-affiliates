<?php

namespace Siren\Incentives\Service\TransactionDetailFilters;

use Siren\Conversions\Core\Models\Conversion;
use Siren\Incentives\Core\Interfaces\TransactionDetailFilterStrategy;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Translations\Core\Services\TranslationService;

class IncludeTaxes implements TransactionDetailFilterStrategy
{
  protected TranslationService $translator;

  public function __construct(TranslationService $translator)
  {
    $this->translator = $translator;
  }

  /**
   * @inheritDoc
   */
  public function shouldIncludeTransactionDetailForProgram(TransactionDetail $detail, int $programId, Conversion $conversion) : bool
  {
    return $detail->getType() === 'tax';
  }

  /**
   * @inheritDoc
   */
  public function getName() : string
  {
    return $this->translator->translate('Taxes');
  }

  public function getDescription(): string
  {
    return $this->translator->translate('Include tax amounts in the commission calculation.');
  }

  /**
   * @inheritDoc
   */
  public static function getId() : string
  {
    return 'includeTaxes';
  }

  public function shouldIncludeTransactionDetailForDistributor(TransactionDetail $detail, int $distributionId) : bool
  {
    return $detail->getType() === 'tax';
  }
}
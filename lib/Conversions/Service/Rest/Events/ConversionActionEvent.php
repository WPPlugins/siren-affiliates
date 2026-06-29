<?php

namespace Siren\Conversions\Service\Rest\Events;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Framework\Abstracts\ModelRestActionEvent;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Models\Conversion;

class ConversionActionEvent extends ModelRestActionEvent
{
    protected static string $model = Conversion::class;
    protected ?int $conversionId = null;

    /**
     * Gets the conversion ID.
     *
     * @return int
     */
    public function getConversionId(): int
    {
        if (!$this->conversionId) {
            if ($this->getAction() === ActionTypes::Create) {
                $this->conversionId = (int) Arr::get($this->response->getJson(), 'id');
            } else {
                $this->conversionId = (int) $this->getRequest()->getParam('id');
            }
        }

        return $this->conversionId;
    }
}

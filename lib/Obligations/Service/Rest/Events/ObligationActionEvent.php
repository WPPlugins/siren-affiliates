<?php

namespace Siren\Obligations\Service\Rest\Events;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Framework\Abstracts\ModelRestActionEvent;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Obligations\Core\Models\Obligation;

class ObligationActionEvent extends ModelRestActionEvent
{
    protected static string $model = Obligation::class;
    protected ?int $obligationId = null;

    /**
     * Gets the obligation ID.
     *
     * @return int
     */
    public function getObligationId(): int
    {
        if (!$this->obligationId) {
            if ($this->getAction() === ActionTypes::Create) {
                $this->obligationId = (int) Arr::get($this->response->getJson(), 'id');
            } else {
                $this->obligationId = (int) $this->getRequest()->getParam('id');
            }
        }

        return $this->obligationId;
    }
}

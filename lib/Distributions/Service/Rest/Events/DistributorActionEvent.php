<?php

namespace Siren\Distributions\Service\Rest\Events;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Framework\Abstracts\ModelRestActionEvent;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Models\Distributor;

class DistributorActionEvent extends ModelRestActionEvent
{
    protected static string $model = Distributor::class;
    protected ?int $distributorId = null;

    /**
     * Gets the distributor ID.
     *
     * For create actions, retrieves from response JSON.
     * For update actions, retrieves from request params.
     *
     * @return int
     */
    public function getDistributorId(): int
    {
        if (!$this->distributorId) {
            if ($this->getAction() === ActionTypes::Create) {
                $this->distributorId = (int) Arr::get($this->response->getJson(), 'id');
            } else {
                $this->distributorId = (int) $this->getRequest()->getParam('id');
            }
        }

        return $this->distributorId;
    }
}

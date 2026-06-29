<?php

namespace Siren\Collaborators\Service\Rest\Events;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Framework\Abstracts\ModelRestActionEvent;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\Collaborator;

class CollaboratorActionEvent extends ModelRestActionEvent
{
    protected static string $model = Collaborator::class;
    protected ?int $collaboratorId = null;

    /**
     * Gets the program ID.
     *
     * @return int
     */
    public function getCollaboratorId(): int
    {
        if(!$this->collaboratorId) {
            if($this->getAction() === ActionTypes::Create) {
                $this->collaboratorId = (int)Arr::get($this->response->getJson(), 'id');
            }else{
                $this->collaboratorId = (int) $this->getRequest()->getParam('id');
            }
        }

        return $this->collaboratorId;
    }
}
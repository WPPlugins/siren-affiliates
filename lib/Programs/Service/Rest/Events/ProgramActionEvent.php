<?php

namespace Siren\Programs\Service\Rest\Events;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Framework\Abstracts\ModelRestActionEvent;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\Program;

class ProgramActionEvent extends ModelRestActionEvent
{
    protected static string $model = Program::class;
    protected ?int $programId = null;

    /**
     * Gets the program ID.
     *
     * @return int
     */
    public function getProgramId(): int
    {
        if(!$this->programId) {
            if($this->getAction() === ActionTypes::Create) {
                $this->programId = (int)Arr::get($this->response->getJson(), 'id');
            }else{
                $this->programId = (int) $this->getRequest()->getParam('id');
            }
        }

        return $this->programId;
    }
}
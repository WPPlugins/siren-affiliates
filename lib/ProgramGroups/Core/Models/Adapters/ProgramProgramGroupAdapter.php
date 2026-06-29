<?php

namespace Siren\ProgramGroups\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\ProgramGroups\Core\Models\ProgramProgramGroup;

class ProgramProgramGroupAdapter implements ModelAdapter
{
    public function toModel(array $item): ProgramProgramGroup
    {
        return new ProgramProgramGroup(
            programId: (int)$item['programId'],
            groupId: (int)$item['groupId']
        );
    }

    public function toArray($model): array
    {
        return [
            'programId' => $model->getProgramId(),
            'groupId' => $model->getGroupId(),
        ];
    }
}

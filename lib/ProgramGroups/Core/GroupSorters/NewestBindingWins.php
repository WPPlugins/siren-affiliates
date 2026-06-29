<?php

namespace Siren\ProgramGroups\Core\GroupSorters;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\ProgramGroups\Core\Interfaces\ProgramSorterStrategy;
use Siren\Programs\Core\Models\Program;
use Siren\Translations\Core\Services\TranslationService;

class NewestBindingWins implements ProgramSorterStrategy
{
    protected EngagementDatastore $engagements;
    protected TranslationService $translator;

    public function __construct(EngagementDatastore $engagements, TranslationService $translator)
    {
        $this->engagements = $engagements;
        $this->translator = $translator;
    }

    public function sortPrograms(array $programs, int $opportunityId): array
    {
        // Get engagements sorted by the date modified for the specific program and opportunity
        /** @var Engagement[] $engagements */
        $engagements = $this->engagements->andWhere([
            ['column' => 'programId', 'operator' => 'IN', 'value' => Arr::pluck($programs, 'id')],
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId]
        ],null, null, 'dateModified', 'DESC');

        $result = [];
        foreach($engagements as $engagement){
            $result[] = Arr::find($programs, fn(Program $program) => $program->getId() === $engagement->getProgramId());
        }

        return Arr::whereNotNull($result);
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'newestBindingWins';
    }

    public function getName(): string
    {
        return $this->translator->translate('Newest Engagement Wins');
    }

    public function getDescription(): string
    {
        return $this->translator->translate('Selects the program that most recently triggered an engagement.');
    }
}

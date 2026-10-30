<?php

namespace Siren\Recipes\Service\Middleware;

use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Recipes\Core\Events\RecipeCollaboratorCouponsExportRequested;
use DateTime;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Recipes\Core\Events\RecipeCollaboratorBindingsExportRequested;

/**
 * Bulk-loads the per-collaborator data the export listener nests under each
 * collaborator entry into in-memory maps keyed by collaboratorId, and stashes
 * them on the request: typed aliases, program bindings, and the bindings other
 * features add, such as distributors.
 *
 * Without this prep, the export listener would issue a query per collaborator
 * per nested concern. With it, the listener reads pre-grouped maps in O(1) per
 * collaborator, and the request makes one query per concern regardless of
 * fleet size.
 *
 * @see \Siren\Collaborators\Service\Listeners\AddCollaboratorsToRecipeExport
 *      consumer of the stashed maps
 */
class PrepareCollaboratorRecipeDataMiddleware implements Middleware
{
    public const ALIASES_PARAM = 'preparedCollaboratorAliases';
    public const PROGRAM_BINDINGS_PARAM = 'preparedCollaboratorProgramBindings';
    public const OTHER_BINDINGS_PARAM = 'preparedCollaboratorOtherBindings';
    public const COUPONS_PARAM = 'preparedCollaboratorCoupons';

    public function __construct(
        protected CollaboratorAliasesDatastore $aliases,
        protected CollaboratorsProgramsDatastore $collaboratorsPrograms,
        protected EventStrategy $events,
    ) {
    }

    public function process(Request $request): void
    {
        $coupons = new RecipeCollaboratorCouponsExportRequested();
        $this->events->broadcast($coupons);
        $fromRecords = $coupons->getCoupons()->wasAnswered();

        // Where coupon records answer, coupon codes leave `aliases` for the
        // `coupons` list.
        $request->setParam(self::ALIASES_PARAM, $this->groupAliases($fromRecords));
        $request->setParam(self::COUPONS_PARAM, $fromRecords ? $coupons->getCoupons()->all() : []);
        $request->setParam(self::PROGRAM_BINDINGS_PARAM, $this->groupProgramBindings());
        $request->setParam(self::OTHER_BINDINGS_PARAM, $this->groupOtherBindings());
    }

    /**
     * @return array<int, list<array{type: string, code: string, issuedDate: string}>>
     */
    protected function groupAliases(bool $withoutCoupons = false): array
    {
        /** @var list<Alias> $records */
        $records = $this->aliases->andWhere([]);

        $map = [];
        foreach ($records as $alias) {
            if ($withoutCoupons && CouponAliasType::isCoupon($alias->getType())) {
                continue;
            }

            $map[$alias->getCollaboratorId()][] = [
                'type' => $alias->getType(),
                'code' => $alias->getCode(),
                'issuedDate' => $alias->getIssuedDate()->format(DateTime::ATOM),
            ];
        }

        return $map;
    }

    /**
     * @return array<int, list<array{targetType: string, targetKey: string}>>
     */
    protected function groupProgramBindings(): array
    {
        /** @var list<CollaboratorsPrograms> $records */
        $records = $this->collaboratorsPrograms->andWhere([]);

        $map = [];
        foreach ($records as $link) {
            $map[$link->getCollaboratorId()][] = [
                'targetType' => 'program',
                'targetKey' => 'program_' . $link->getProgramId(),
            ];
        }

        return $map;
    }

    /**
     * The bindings other features add, each feature reading its own rows
     * once for every collaborator.
     *
     * @return array<int, list<array{targetType: string, targetKey: string}>>
     */
    protected function groupOtherBindings(): array
    {
        $request = new RecipeCollaboratorBindingsExportRequested();
        $this->events->broadcast($request);

        return $request->getBindings();
    }
}

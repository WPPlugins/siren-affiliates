<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Core\Core\Interfaces\CurrentRequestStrategy;
use Siren\Recipes\Core\Events\RecipeExportRequested;
use Siren\Recipes\Service\Middleware\PrepareCollaboratorRecipeDataMiddleware;

/**
 * Contributes the `collaborators` stanza to a recipe export, including each
 * collaborator's typed aliases and bindings to programs and distributors.
 *
 * Aliases and bindings are nested on the collaborator entry rather than emitted
 * as separate top-level stanzas so the export round-trips through
 * {@see \Siren\Recipes\Service\Listeners\CreateRecipeCollaborators}, which reads
 * them back from the same shape.
 *
 * The nested data is bulk-loaded by
 * {@see PrepareCollaboratorRecipeDataMiddleware} on the export request and
 * stashed on the request as collaboratorId-keyed maps. This listener reads them
 * back via {@see CurrentRequestStrategy}, so building the stanza is O(N)
 * collaborator iteration plus O(1) map lookups — no per-entry datastore
 * round-trips.
 *
 * @implements CanHandle<RecipeExportRequested>
 */
class AddCollaboratorsToRecipeExport implements CanHandle
{
    /** Someone only invited is not a collaborator yet, so a recipe leaves them out. */
    protected const COLLABORATORS_ONLY = [
        ['column' => 'status', 'operator' => '!=', 'value' => Collaborator::INVITED],
    ];

    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected CurrentRequestStrategy $currentRequest,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeExportRequested || !$event->wants('collaborators')) {
            return;
        }

        try {
            if ($event->sizesOnly) {
                $event->setSize('collaborators', (int) $this->collaborators->countAndWhere(self::COLLABORATORS_ONLY));
                return;
            }

            $request = $this->currentRequest->getCurrentRequest();
            $aliases = $this->paramAsMap($request, PrepareCollaboratorRecipeDataMiddleware::ALIASES_PARAM);
            $coupons = $this->paramAsMap($request, PrepareCollaboratorRecipeDataMiddleware::COUPONS_PARAM);
            $programBindings = $this->paramAsMap($request, PrepareCollaboratorRecipeDataMiddleware::PROGRAM_BINDINGS_PARAM);
            $otherBindings = $this->paramAsMap($request, PrepareCollaboratorRecipeDataMiddleware::OTHER_BINDINGS_PARAM);

            /** @var list<Collaborator> $records */
            $records = $this->collaborators->andWhere(self::COLLABORATORS_ONLY);
            $out = [];
            foreach ($records as $collaborator) {
                $id = $collaborator->getId();
                $entry = [
                    'email' => $collaborator->getEmail() ?? '',
                    'fullName' => $collaborator->getFullName() ?? '',
                    'status' => $collaborator->getStatus() ?? 'active',
                ];

                $entryAliases = $aliases[$id] ?? [];
                if ($entryAliases !== []) {
                    $entry['aliases'] = $entryAliases;
                }

                $entryCoupons = $coupons[$id] ?? [];
                if ($entryCoupons !== []) {
                    $entry['coupons'] = $entryCoupons;
                }

                $entryBindings = array_merge(
                    $programBindings[$id] ?? [],
                    $otherBindings[$id] ?? [],
                );
                if ($entryBindings !== []) {
                    $entry['bindings'] = $entryBindings;
                }

                $out['collaborator_' . $id] = $entry;
            }

            // Schema requires the stanza to be a JSON object when present.
            // Empty PHP arrays serialize as JSON arrays, so omit the stanza
            // entirely when there's nothing to emit — the schema treats every
            // top-level stanza as optional.
            if ($out !== []) {
                $event->addStanza('collaborators', $out);
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @return array<int, list<mixed>>
     */
    protected function paramAsMap(?Request $request, string $param): array
    {
        if ($request === null) {
            return [];
        }

        $raw = $request->getParam($param);
        return is_array($raw) ? $raw : [];
    }
}

<?php

namespace Siren\Programs\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;

/**
 * Saves which steps of the create wizard a draft program has been through,
 * from the request's `setupProgress`, a list of step keys.
 *
 * Kept in the configs row `(type = 'program', subtype = <program id>,
 * configKey = 'setupProgress')` as a JSON list, so it moves to Siren Cloud
 * with the program's other settings. Read back by the `setupProgress` field
 * resolver on the program routes.
 *
 * - absent: nothing changes.
 * - a list: replaces the saved one. The step keys are those in STEP_KEYS, in
 *   that order, each once, whatever order the request sent. The route's
 *   validation has already refused any other key.
 * - an empty list: deletes the row.
 *
 * A failed write logs the program id and the step keys at error level, then
 * throws, so the save never reports success. On Siren Cloud the create and
 * update routes run in a database transaction with their interceptors, so
 * the whole save is undone and answers 500 with nothing saved. On WordPress
 * nothing undoes it: the REST strategy runs no unit of work, and the bound
 * one, PassthroughUnitOfWork, has no transaction. The program's row keeps
 * the other values that save sent, and the save answers 500. The wizard
 * sends every value with each save, so sending it again repairs the draft.
 *
 * It acts only when ProgramActionEvent::isSingleSave() is true: a Create or
 * an Update that ProgramBulkAction did not raise. A read, a delete or a bulk
 * action carrying `setupProgress` writes nothing. It is new with this change, so no other rule ever shipped.
 *
 * @implements CanHandle<ProgramActionEvent>
 */
class SaveProgramSetupProgress implements CanHandle
{
    public const FIELD = 'setupProgress';
    public const CONFIG_KEY = 'setupProgress';

    /**
     * The create wizard's steps a draft can finish, in order. `rules` is the
     * "Before a sale" step and `after` the "After a sale" step. Review is never
     * saved, since finishing it makes the program live instead. Mirrors
     * PROGRAM_WIZARD_STEPS in the frontend, less Review.
     */
    public const STEP_KEYS = ['basics', 'who', 'links', 'rules', 'after', 'credit', 'sale', 'earn'];

    public function __construct(protected ConfigDatastore $configs, protected LoggerStrategy $logger)
    {
    }

    /**
     * @throws DatastoreErrorException When the row can't be written or deleted.
     */
    public function handle(Event $event): void
    {
        if (!$event->isSingleSave()) {
            return;
        }

        $request = $event->getRequest();

        if (!$request->hasParam(self::FIELD)) {
            return;
        }

        $submitted = $request->getParam(self::FIELD);

        if (!is_array($submitted)) {
            return;
        }

        $programId = $event->getProgramId();
        $steps = $this->inWizardOrder($submitted);

        try {
            if ($steps === []) {
                $this->configs->deleteConfig('program', (string) $programId, self::CONFIG_KEY);
            } else {
                $this->configs->setConfig('program', (string) $programId, self::CONFIG_KEY, (string) json_encode($steps));
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->error(
                sprintf(
                    'Could not save the setup progress of program %d (%s): %s',
                    $programId,
                    implode(',', $steps),
                    $e->getMessage()
                ),
                ['programId' => $programId, 'setupProgress' => $steps]
            );

            throw $e;
        }
    }

    /**
     * The step keys of STEP_KEYS that the list names, in wizard order, each
     * once. A key that isn't a step is dropped.
     *
     * @param array<int|string, mixed> $submitted
     * @return string[]
     */
    protected function inWizardOrder(array $submitted): array
    {
        return array_values(array_filter(self::STEP_KEYS, fn(string $key) => in_array($key, $submitted, true)));
    }
}

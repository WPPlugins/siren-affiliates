<?php

namespace Siren\Programs\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Interfaces\SaleRuleProvider;
use Siren\Programs\Core\Services\SaleRuleSettings;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Validations\Core\IsBoolean;

/**
 * Saves a program's sale rules, one boolean field per registered rule, named
 * by the rule's id.
 *
 * - It acts only on a single save: a create, or an update that a bulk action
 *   did not raise.
 * - A rule left out of the request writes nothing. A new program then has no
 *   row and takes the rule's default, and an updated one keeps its value.
 * - The routes refuse a value that is not true or false with a 400 before
 *   anything is written ({@see \Siren\Programs\Service\Rest\Services\SaleRuleFields}).
 * - A failed write is not swallowed, so the merchant never believes a rule
 *   changed that did not.
 *
 * Every edition saves them. No plan gates a sale rule.
 *
 * @implements CanHandle<ProgramActionEvent>
 */
class SaveProgramSaleRules implements CanHandle
{
    public function __construct(protected SaleRuleProvider $rules, protected SaleRuleSettings $settings)
    {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function handle(Event $event): void
    {
        if (!$event->isSingleSave()) {
            return;
        }

        $request = $event->getRequest();

        foreach ($this->rules->getKeys() as $id) {
            if (!$request->hasParam($id)) {
                continue;
            }

            $on = IsBoolean::parse($request->getParam($id));

            if ($on !== null) {
                $this->settings->save(SaleRuleSettings::PROGRAM, $event->getProgramId(), $id, $on);
            }
        }
    }
}

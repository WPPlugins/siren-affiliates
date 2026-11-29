<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Interfaces\SaleRuleProvider;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Services\SaleRuleSettings;

/**
 * The read side of a program's sale rules, for the program routes' `fields`:
 * one boolean per registered rule, named by its id, true when the program
 * has it on. A program with no saved value reads as the rule's default.
 *
 * @implements CanHandle<ProgramResolverRegistryInitiated>
 */
class RegisterProgramSaleRuleResolvers implements CanHandle
{
    public function __construct(protected SaleRuleProvider $rules, protected SaleRuleSettings $settings)
    {
    }

    /**
     * @param ProgramResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        foreach ($this->rules->getKeys() as $id) {
            $event->addResolver($id, fn(Program $program): bool => $this->settings->isOn(SaleRuleSettings::PROGRAM, $program->getId(), $id));
        }
    }
}

<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

/**
 * Registers the notes a program's sale rules write on a sale, on every
 * edition (docs/architecture/enrollers-own-purchases.md, section 2).
 *
 * `{programName}` and `{collaboratorName}` come from the records each note
 * links to. `{ruleLabel}` and `{names}` are kept with the note, as they read
 * when the sale was scored ({@see \Siren\Notes\Core\Support\NoteDetails}).
 *
 * @see \Siren\Notes\Engine\Service\Listeners\CreateNoteForEngagementLeftOutOfSale
 * @see \Siren\Notes\Engine\Service\Listeners\CreateNoteForSaleRulesUnchecked
 * @see \Siren\Notes\Engine\Service\Listeners\CreateNoteForDistributorSaleRulesUnchecked
 * @implements CanHandle<NoteBlueprintRegistryInitiated>
 */
class RegisterSaleRuleNoteBlueprints implements CanHandle
{
    /** A rule left a collaborator out of a sale. */
    public const LEFT_OUT = 'sale_left_out_by_rule';

    /** The first rule left an engagement out of a lead or custom event, which has no sale. */
    public const LEFT_OUT_NO_SALE = 'conversion_left_out_by_rule';

    /** The rules could not tell who sent a lead or custom event, so its rewards are held. */
    public const UNCHECKED_NO_SALE = 'conversion_rules_unchecked';

    /** The rules could not tell who placed a sale, so its rewards are held. */
    public const UNCHECKED = 'sale_rules_unchecked';

    /** A distributor's rules could not tell who placed a sale, so it has not counted it. */
    public const DISTRIBUTOR_UNCHECKED = 'distributor_sale_rules_unchecked';

    /**
     * @param NoteBlueprintRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addNote(self::LEFT_OUT, fn(array $data) => 'This sale was left out of {programName} for {collaboratorName}, since the program is set to "{ruleLabel}".');
        $event->addNote(self::UNCHECKED, fn(array $data) => 'Siren could not check who placed this order, so its rewards are held. The people this program could have credited were {names}.');
        $event->addNote(self::LEFT_OUT_NO_SALE, fn(array $data) => 'This lead or event was left out of {programName} for {collaboratorName}, since the program is set to "{ruleLabel}".');
        $event->addNote(self::UNCHECKED_NO_SALE, fn(array $data) => 'Siren could not check who sent this lead or event, so its rewards are held. The people this program could have credited were {names}.');
        $event->addNote(self::DISTRIBUTOR_UNCHECKED, fn(array $data) => 'Siren could not check who placed this order, so {distributorName} has not counted it for {names}. It counts once a manager approves one of the order\'s rewards.');
    }
}

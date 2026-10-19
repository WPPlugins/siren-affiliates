<?php

namespace Siren\Core\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Core\Core\Models\ReferencedRecordRules;

/**
 * Broadcast while a write route builds its middleware, so a feature that adds
 * its own record-id params to that route can have them checked before the
 * write. Listeners look at {@see ReferencedRecordRules::getSubject()} and add
 * their params to the routes they extend.
 */
final class ReferencedRecordRulesInitiated implements Event
{
    public function __construct(private readonly ReferencedRecordRules $rules)
    {
    }

    public function getRules(): ReferencedRecordRules
    {
        return $this->rules;
    }

    public static function getId(): string
    {
        return 'referenced_record_rules_initiated';
    }
}

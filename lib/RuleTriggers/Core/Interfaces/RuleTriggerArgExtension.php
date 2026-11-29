<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;

/**
 * Settings another module adds to a trigger it didn't register, such as
 * Cloud's application form tests on "approved". The trigger keeps one id.
 *
 * RB1a declares the interface only. RB1b registers and applies extensions.
 */
interface RuleTriggerArgExtension extends HasArgDefinitions
{
    /** The trigger id the extension adds settings to. */
    public function getTriggerId(): string;

    /**
     * Whether the event passes the extension's settings.
     *
     * @param array<string, mixed> $args The rule's stored settings, the extension's among them.
     */
    public function matches(Event $event, array $args): bool;

    /**
     * The subject with what the extension knows added to it.
     *
     * @param array<string, mixed> $args
     */
    public function enrich(RuleTriggerSubject $subject, Event $event, array $args): RuleTriggerSubject;
}

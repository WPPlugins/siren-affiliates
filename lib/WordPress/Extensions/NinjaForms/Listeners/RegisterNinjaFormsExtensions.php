<?php

namespace Siren\WordPress\Extensions\NinjaForms\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\WordPress\Extensions\NinjaForms\Services\CollaboratorMergeTags;
use Siren\WordPress\Extensions\NinjaForms\Services\CollaboratorSignupAction;

/**
 * Registers Siren's Ninja Forms extensions (the custom collaborator-signup Action, and
 * later the merge tags) with the running Ninja Forms instance.
 *
 * This is the Ninja Forms counterpart to InitializeGravityFormsAddon. It runs on the
 * Siren `Ready` event, which fires on WordPress `init`. Like the Gravity Forms listener,
 * its Ninja-Forms-bound collaborators are constructor-injected — PHPNomad instantiates a
 * listener only when its event fires, so by the time this is built Ninja Forms (and
 * therefore NF_Abstracts_Action, the Action's parent) is guaranteed loaded.
 *
 * Why we append to Ninja_Forms()->actions directly instead of using the official
 * `ninja_forms_register_actions` filter:
 *
 *   Ninja Forms applies that filter inside its own `plugins_loaded` callback (priority
 *   10). The Siren extension's listener registration runs via ExtensionInit, also on
 *   `plugins_loaded` at priority 10 — and because the Ninja Forms plugin loads BEFORE the
 *   Siren plugin (confirmed: ninja-forms is earlier in active_plugins), Ninja Forms'
 *   callback runs first and applies the filter before we could ever hook it. We would
 *   silently lose the race and the Action would never appear.
 *
 *   By the `Ready`/`init` moment, Ninja Forms has already built and stored its action
 *   registry (Ninja_Forms()->actions). Appending to that array — the very property the
 *   filter populates — is therefore timing-safe and independent of plugin load order.
 *   The registry is consulted on every relevant request (admin form builder and the
 *   front-end submission AJAX handler, both of which run after `init`), so the Action is
 *   present both for configuration and for processing.
 *
 * @implements CanHandle<Ready>
 */
class RegisterNinjaFormsExtensions implements CanHandle
{
    protected CollaboratorSignupAction $signupAction;

    protected CollaboratorMergeTags $mergeTags;

    public function __construct(
        CollaboratorSignupAction $signupAction,
        CollaboratorMergeTags $mergeTags
    ) {
        $this->signupAction = $signupAction;
        $this->mergeTags = $mergeTags;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if (!function_exists('Ninja_Forms')) {
            return;
        }

        $ninjaForms = Ninja_Forms();

        if (isset($ninjaForms->actions)) {
            $ninjaForms->actions[CollaboratorSignupAction::ACTION_NAME] = $this->signupAction;
        }

        if (isset($ninjaForms->merge_tags)) {
            $ninjaForms->merge_tags[CollaboratorMergeTags::GROUP_ID] = $this->mergeTags;
        }
    }
}

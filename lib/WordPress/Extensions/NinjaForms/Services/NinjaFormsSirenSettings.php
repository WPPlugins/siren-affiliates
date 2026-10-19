<?php

namespace Siren\WordPress\Extensions\NinjaForms\Services;

use RuntimeException;

/**
 * Where Ninja Forms keeps the Siren record ids a merchant picks: a form's
 * collaborator setting and its Siren sign-up actions' program.
 *
 * Ninja Forms answers a submission from a cached copy of the form, so a
 * form whose settings change has its cache rebuilt from the saved settings.
 */
class NinjaFormsSirenSettings
{
    /**
     * @return int[]
     */
    public function formIds(): array
    {
        $ids = [];

        /** @phpstan-ignore function.notFound (Ninja Forms defines it at runtime) */
        $forms = Ninja_Forms()->form()->get_forms();

        foreach ((array) $forms as $form) {
            $ids[] = (int) $form->get_id();
        }

        return $ids;
    }

    public function formSetting(int $formId, string $key): mixed
    {
        /** @phpstan-ignore function.notFound (Ninja Forms defines it at runtime) */
        return Ninja_Forms()->form($formId)->get()->get_setting($key);
    }

    public function saveFormSetting(int $formId, string $key, mixed $value): void
    {
        /** @phpstan-ignore function.notFound (Ninja Forms defines it at runtime) */
        $form = Ninja_Forms()->form($formId)->get();
        $form->update_setting($key, $value);
        $form->save();
    }

    /**
     * One setting of each of the form's actions of a type.
     *
     * @return array<int, mixed> Action id => setting value.
     */
    public function actionSettings(int $formId, string $type, string $key): array
    {
        $settings = [];

        /** @phpstan-ignore function.notFound (Ninja Forms defines it at runtime) */
        $actions = Ninja_Forms()->form($formId)->get_actions();

        foreach ((array) $actions as $action) {
            if ($action->get_setting('type') === $type) {
                $settings[(int) $action->get_id()] = $action->get_setting($key);
            }
        }

        return $settings;
    }

    public function saveActionSetting(int $formId, int $actionId, string $key, mixed $value): void
    {
        /** @phpstan-ignore function.notFound (Ninja Forms defines it at runtime) */
        $actions = Ninja_Forms()->form($formId)->get_actions();

        foreach ((array) $actions as $action) {
            if ((int) $action->get_id() === $actionId) {
                $action->update_setting($key, $value);
                $action->save();

                return;
            }
        }

        throw new RuntimeException(\esc_html("Action {$actionId} is not on form {$formId}."));
    }

    /**
     * Rebuilds the cached copy Ninja Forms answers submissions from. A
     * version without the rebuild drops the copy, and Ninja Forms builds a
     * new one from the saved form on its next load.
     */
    public function refresh(int $formId): void
    {
        if (is_callable(['WPN_Helper', 'build_nf_cache'])) {
            call_user_func(['WPN_Helper', 'build_nf_cache'], $formId);

            return;
        }

        if (is_callable(['WPN_Helper', 'delete_nf_cache'])) {
            call_user_func(['WPN_Helper', 'delete_nf_cache'], $formId);
        }

        delete_option('nf_form_' . $formId);
    }
}

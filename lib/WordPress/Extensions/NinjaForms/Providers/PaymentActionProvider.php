<?php

namespace Siren\WordPress\Extensions\NinjaForms\Providers;

class PaymentActionProvider
{
    /**
     * Determine if a form represents a sale by checking for an active payment action.
     *
     * Ninja Forms has no native product field. Commerce is expressed through a payment
     * action (Collect Payment / PayPal / Stripe), all of which inherit the core-defined
     * `payment_total` setting. The presence of an active one marks the submission as a
     * sale; its absence makes it a lead. This is the Ninja Forms equivalent of Gravity
     * Forms' hasEcommerceFields().
     *
     * @param array<int, mixed> $actions The form's actions, as returned by Ninja_Forms()->form($id)->get_actions().
     *
     * @return bool
     */
    public function hasPaymentAction(array $actions): bool
    {
        return $this->getPaymentActionSettings($actions) !== null;
    }

    /**
     * Return the settings of the first active payment action, or null if the form has none.
     *
     * The payment action carries the data the transaction details factory needs (payment_total,
     * payment_total_type). This is the single source of truth for both "is this a sale?"
     * and "what is the amount?".
     *
     * @param array<int, mixed> $actions The form's actions, as returned by Ninja_Forms()->form($id)->get_actions().
     *
     * @return array<string, mixed>|null
     */
    public function getPaymentActionSettings(array $actions): ?array
    {
        foreach ($actions as $action) {
            $settings = (is_object($action) && method_exists($action, 'get_settings'))
                ? $action->get_settings()
                : (array) $action;

            $isActive = !empty($settings['active']);
            // A real payment action carries a MEANINGFUL payment_total (an amount or a field
            // reference). Non-payment actions can still expose an empty/"0" payment_total key
            // — our own Siren signup Action inherits one from NF_Abstracts_Action — so a bare
            // array_key_exists() would misclassify a plain lead form as a sale and suppress its
            // LeadTriggered event. Note empty('0') === true in PHP, so a "0" total is correctly
            // treated as "no payment".
            $hasPaymentTotal = !empty($settings['payment_total']);

            if ($isActive && $hasPaymentTotal) {
                return $settings;
            }
        }

        return null;
    }
}

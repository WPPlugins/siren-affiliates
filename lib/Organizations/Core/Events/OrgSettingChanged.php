<?php

namespace Siren\Organizations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A member saved one of the org's settings, such as its billing controls,
 * its payout provider keys or its time zone.
 *
 * Broadcast by the endpoint that saved it, once the save worked, so it
 * always stands for a person's own request. It names the setting and never
 * carries the value of a key, secret, token or address. `details` holds only
 * plain words a note may keep, such as a time zone or a currency, and a
 * listener keeps only the details it knows for that setting.
 */
final class OrgSettingChanged implements Event
{
    public const BILLING_SETTINGS = 'billing_settings';
    public const USAGE_CREDITS_BOUGHT = 'usage_credits_bought';
    public const STRIPE_KEYS = 'stripe_keys';
    public const PAYPAL_CONNECTION = 'paypal_connection';
    public const PAYOUT_METHOD_SET = 'payout_method_set';
    public const PAYOUT_METHOD_REMOVED = 'payout_method_removed';
    public const TIME_ZONE = 'time_zone';
    public const MOVE_EMAILS = 'move_emails';
    public const NOTIFICATION_REPLY_TO = 'notification_reply_to';
    /** Cloud only. No details: the picture is not words a note can keep. */
    public const LOGO_SET = 'logo_set';
    /** Cloud only. No details. */
    public const LOGO_REMOVED = 'logo_removed';

    /**
     * @param string $setting One of this class's constants.
     * @param array<string, string> $details Plain words about the change, never a secret or an address.
     */
    public function __construct(
        public readonly string $setting,
        public readonly array $details = [],
    ) {
    }

    public static function getId(): string
    {
        return 'org_setting_changed';
    }
}

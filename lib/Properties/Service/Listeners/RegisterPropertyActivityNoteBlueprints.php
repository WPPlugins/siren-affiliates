<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

/**
 * Registers the activity-feed templates for changes to a Property.
 *
 * `{propertyName}`, `{programName}`, `{collaboratorName}` and `{memberEmail}`
 * come from the records each note links to
 * ({@see RegisterPropertyNoteSourceDataResolvers} and the default resolvers).
 * `{integration}`, `{couponCode}` and `{productName}` are stored with the note
 * ({@see \Siren\Notes\Core\Support\NoteDetails}), as is `{propertyName}` for a
 * Property that was deleted. No template names a secret, token or key.
 *
 * @implements CanHandle<NoteBlueprintRegistryInitiated>
 */
class RegisterPropertyActivityNoteBlueprints implements CanHandle
{
    public const PROPERTY_CREATED = 'property_created';
    public const PROPERTY_UPDATED = 'property_updated';
    public const PROPERTY_DELETED = 'property_deleted';

    public const PROGRAM_ADDED = 'program_added_to_property';
    public const PROGRAM_REMOVED = 'program_removed_from_property';

    public const INTEGRATION_CONNECTED = 'property_integration_connected';
    public const INTEGRATION_TEST_CONNECTED = 'property_integration_test_mode_connected';
    public const INTEGRATION_SECRET_REPLACED = 'property_integration_secret_replaced';
    public const INTEGRATION_TEST_SECRET_REPLACED = 'property_integration_test_mode_secret_replaced';
    public const INTEGRATION_DISCONNECTED = 'property_integration_disconnected';
    public const INTEGRATION_TEST_DISCONNECTED = 'property_integration_test_mode_disconnected';

    public const SITE_CONNECTED = 'property_site_connected';
    public const SITE_DISCONNECTED = 'property_site_disconnected';

    public const COUPON_ASSIGNED = 'coupon_code_assigned_on_property';
    public const COUPON_UNASSIGNED = 'coupon_code_unassigned_on_property';
    public const COUPON_ASSIGNED_TO_SOURCE = 'coupon_code_assigned';
    public const COUPON_UNASSIGNED_FROM_SOURCE = 'coupon_code_unassigned';

    public const PRODUCT_OWNER_ADDED = 'product_owner_added_on_property';
    public const PRODUCT_OWNER_REMOVED = 'product_owner_removed_on_property';
    public const PRODUCT_OWNER_ADDED_FOR_SOURCE = 'product_owner_added';
    public const PRODUCT_OWNER_REMOVED_FOR_SOURCE = 'product_owner_removed';

    public const MEMBER_ACCESS_GRANTED = 'member_property_access_granted';
    public const MEMBER_ACCESS_REMOVED = 'member_property_access_removed';

    /**
     * Every template, by blueprint key.
     *
     * @return array<string, string>
     */
    public static function templates(): array
    {
        return [
            self::PROPERTY_CREATED => 'Property {propertyName} was created.',
            self::PROPERTY_UPDATED => 'Property {propertyName} was updated.',
            self::PROPERTY_DELETED => 'Property {propertyName} was deleted.',

            self::PROGRAM_ADDED => 'Program {programName} was added to {propertyName}.',
            self::PROGRAM_REMOVED => 'Program {programName} was removed from {propertyName}.',

            self::INTEGRATION_CONNECTED => '{integration} was connected to {propertyName}.',
            self::INTEGRATION_TEST_CONNECTED => '{integration} test mode was connected to {propertyName}.',
            self::INTEGRATION_SECRET_REPLACED => 'The {integration} signing secret for {propertyName} was replaced.',
            self::INTEGRATION_TEST_SECRET_REPLACED => 'The {integration} test mode signing secret for {propertyName} was replaced.',
            self::INTEGRATION_DISCONNECTED => '{integration} was disconnected from {propertyName}.',
            self::INTEGRATION_TEST_DISCONNECTED => '{integration} test mode was disconnected from {propertyName}.',

            self::SITE_CONNECTED => 'WordPress was connected to {propertyName}.',
            self::SITE_DISCONNECTED => 'WordPress was disconnected from {propertyName}.',

            self::COUPON_ASSIGNED => 'Coupon code {couponCode} for {integration} on {propertyName} now belongs to {collaboratorName}.',
            self::COUPON_UNASSIGNED => 'Coupon code {couponCode} for {integration} on {propertyName} no longer belongs to {collaboratorName}.',
            self::COUPON_ASSIGNED_TO_SOURCE => 'Coupon code {couponCode} for {integration} now belongs to {collaboratorName}.',
            self::COUPON_UNASSIGNED_FROM_SOURCE => 'Coupon code {couponCode} for {integration} no longer belongs to {collaboratorName}.',

            self::PRODUCT_OWNER_ADDED => '{collaboratorName} now owns {productName} on {propertyName}.',
            self::PRODUCT_OWNER_REMOVED => '{collaboratorName} no longer owns {productName} on {propertyName}.',
            self::PRODUCT_OWNER_ADDED_FOR_SOURCE => '{collaboratorName} now owns {productName}.',
            self::PRODUCT_OWNER_REMOVED_FOR_SOURCE => '{collaboratorName} no longer owns {productName}.',

            self::MEMBER_ACCESS_GRANTED => '{memberEmail} was given access to {propertyName}.',
            self::MEMBER_ACCESS_REMOVED => '{memberEmail} no longer has access to {propertyName}.',
        ];
    }

    /**
     * @param NoteBlueprintRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        foreach (self::templates() as $key => $template) {
            $event->addNote($key, fn(array $data) => $template);
        }
    }
}

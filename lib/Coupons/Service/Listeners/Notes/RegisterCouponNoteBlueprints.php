<?php

namespace Siren\Coupons\Service\Listeners\Notes;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

/**
 * The wording of a coupon's own activity: merges and splits.
 *
 * @implements CanHandle<NoteBlueprintRegistryInitiated>
 */
class RegisterCouponNoteBlueprints implements CanHandle
{
    public const COUPONS_MERGED = 'coupons_merged';
    public const COUPON_SPLIT = 'coupon_identity_split';

    /**
     * @return array<string, string>
     */
    public static function templates(): array
    {
        return [
            self::COUPONS_MERGED => 'Merged {mergedCodes} into {survivorCode}.',
            self::COUPON_SPLIT => 'Split {splitCode} at {integration} into its own coupon.',
        ];
    }

    /**
     * @param NoteBlueprintRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        foreach (self::templates() as $key => $template) {
            $event->addNote($key, fn (array $data) => $template);
        }
    }
}

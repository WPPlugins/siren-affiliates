<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired when a conversion is moved to pending status via a bulk action.
 *
 * Carries the conversion ID so downstream listeners can look up the entity
 * and create activity notes.
 *
 * @see \Siren\Conversions\Service\Rest\ConversionBulkAction
 */
class ConversionPending implements Event
{
    protected int $conversionId;

    /**
     * @param int $conversionId The ID of the conversion that was marked as pending.
     */
    public function __construct(int $conversionId)
    {
        $this->conversionId = $conversionId;
    }

    /**
     * Returns the ID of the conversion that was marked pending.
     *
     * @return int
     */
    public function getConversionId(): int
    {
        return $this->conversionId;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'conversion_pending';
    }
}

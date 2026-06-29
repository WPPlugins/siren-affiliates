<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Models\Conversion;

class ConversionRejected implements Event
{
    protected Conversion $conversion;

    public function __construct(Conversion $conversion)
    {
        $this->conversion = $conversion;
    }

    /**
     * @return Conversion
     */
    public function getConversion(): Conversion
    {
        return $this->conversion;
    }

    /**
     * Returns the unique event identifier for this conversion rejection event.
     *
     * @return string The event identifier.
     */
    public static function getId(): string
    {
        return 'conversion_rejected';
    }
}
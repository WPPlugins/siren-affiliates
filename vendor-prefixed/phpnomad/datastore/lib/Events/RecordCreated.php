<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Events;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class RecordCreated implements Event
{
    protected DataModel $record;

    public function __construct(DataModel $record)
    {
        $this->record = $record;
    }

    public function getRecord(): DataModel
    {
        return $this->record;
    }

    public static function getId(): string
    {
        return 'record_created';
    }
}
<?php

namespace Siren\StoreRecords\Core\Exceptions;

/**
 * The member can't reach every Property among the records' identities, so
 * they may not merge or split them: the change would alter who those stores
 * credit.
 */
class RecordNotReachableException extends MergeRefusedException
{
}

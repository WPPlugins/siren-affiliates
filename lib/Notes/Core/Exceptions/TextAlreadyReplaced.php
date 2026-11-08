<?php

namespace Siren\Notes\Core\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Another edit already replaced the text an edit started from.
 *
 * @see \Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastore::keep()
 */
class TextAlreadyReplaced extends DatastoreErrorException
{
}

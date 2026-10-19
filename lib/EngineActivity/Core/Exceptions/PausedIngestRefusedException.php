<?php

namespace Siren\EngineActivity\Core\Exceptions;

/**
 * A queued event that would have been refused had it arrived live, and so can never be processed.
 *
 * The endpoint answers such a request with a 4xx when the engine is running,
 * and the sender would not retry it. The replay drops it the same way, with a
 * log line, rather than retrying it forever.
 */
class PausedIngestRefusedException extends \RuntimeException
{
}

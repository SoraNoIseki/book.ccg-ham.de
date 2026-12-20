<?php

namespace Soranoiseki\BookGroup\Services;

/** The online book lookup is unusable (key missing/invalid, quota used up, outage). The message is shown to the user. */
class BookLookupException extends \RuntimeException
{
}

<?php

declare(strict_types=1);

namespace TwelveHappy\Laravel;

use RuntimeException;

/** Something 12happy or the network refused, as a sentence for a person. Never holds the API key. The code is the HTTP status, or 0. */
final class TwelveHappyException extends RuntimeException {}

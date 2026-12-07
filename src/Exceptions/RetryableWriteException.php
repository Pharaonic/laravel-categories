<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Exceptions;

use RuntimeException;

/**
 * A concurrent write changed what this write read, so the write must run
 * again from the start. The package runs it again when it opened the
 * transaction; inside a caller's transaction the caller receives it.
 */
final class RetryableWriteException extends RuntimeException
{
}

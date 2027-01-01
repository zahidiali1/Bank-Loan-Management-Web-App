<?php

declare(strict_types=1);

namespace App\Service\Database;

/**
 * Raised when a database-browser request references an unknown table/column
 * or a value that cannot be converted for its column type.
 */
final class DatabaseValidationException extends \InvalidArgumentException
{
}

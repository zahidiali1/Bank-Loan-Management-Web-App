<?php

declare(strict_types=1);

namespace App\Service\Database;

/**
 * Raised when an administrator-entered SQL statement cannot be executed.
 */
final class DatabaseSqlException extends \RuntimeException
{
}

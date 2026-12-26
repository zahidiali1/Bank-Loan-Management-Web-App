<?php

declare(strict_types=1);

namespace App\Service\Loan\Exception;

/**
 * Raised when a loan application action is not allowed in its current state.
 */
final class WorkflowException extends \RuntimeException
{
}

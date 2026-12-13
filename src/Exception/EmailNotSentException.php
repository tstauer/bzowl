<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * The mail server did not take an e-mail. Carries its code only: its answer
 * often names the address, which would end up in the log and in the queue.
 */
final class EmailNotSentException extends RuntimeException
{
    public function __construct(int $code)
    {
        parent::__construct(sprintf('The mail server did not take the e-mail (code %d).', $code), $code);
    }
}

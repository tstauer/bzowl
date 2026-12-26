<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/** An import does not go on; the message tells the operator why. Nothing stays written. */
final class ImportStoppedException extends RuntimeException
{
}

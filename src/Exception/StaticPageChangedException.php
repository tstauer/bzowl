<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/** Another admin saved the page after this one opened it; nothing was saved. */
final class StaticPageChangedException extends RuntimeException
{
}

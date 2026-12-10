<?php

declare(strict_types=1);

namespace App\Validator;

use Attribute;
use Symfony\Component\Validator\Constraint;

/**
 * Refuses a name another team has, quoting it as the reference does:
 * "“Night Shift” is already a team. Choose another name." The database
 * compares the names, so in MySQL "night shift" is taken by "Night Shift" too.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class TeamNameTaken extends Constraint
{
    public string $message = '“{{ name }}” is already a team. Choose another name.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}

<?php

declare(strict_types=1);

namespace App\Validator;

use Attribute;
use Symfony\Component\Validator\Constraint;

/**
 * Refuses a username another account has, quoted as in TeamNameTaken. A deleted
 * player keeps theirs, so it is taken too.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class UsernameTaken extends Constraint
{
    public string $message = '“{{ name }}” is already taken. Choose another name.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}

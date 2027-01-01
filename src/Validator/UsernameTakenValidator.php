<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class UsernameTakenValidator extends ConstraintValidator
{
    public function __construct(private readonly UserRepository $userRepository)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UsernameTaken) {
            throw new UnexpectedTypeException($constraint, UsernameTaken::class);
        }
        if (!$value instanceof UserEntity || $value->username === '') {
            return;
        }

        $other = $this->userRepository->findOneBy(['username' => $value->username]);
        if ($other === null || $other === $value) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ name }}', $value->username)
            ->atPath('username')
            ->addViolation();
    }
}

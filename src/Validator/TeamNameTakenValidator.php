<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\TeamEntity;
use App\Repository\TeamRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class TeamNameTakenValidator extends ConstraintValidator
{
    public function __construct(private readonly TeamRepository $teamRepository)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof TeamNameTaken) {
            throw new UnexpectedTypeException($constraint, TeamNameTaken::class);
        }
        if (!$value instanceof TeamEntity || $value->name === '') {
            return;
        }

        $other = $this->teamRepository->findOneBy(['name' => $value->name]);
        if ($other === null || $other === $value) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ name }}', $value->name)
            ->atPath('name')
            ->addViolation();
    }
}

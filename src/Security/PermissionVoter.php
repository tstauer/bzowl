<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class PermissionVoter extends Voter
{
    use AdminVoterTrait;
    use AnonVoterTrait;

    public function __construct(protected array $anonPermissions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        // we have specialized voters for each subject
        if ($subject !== null) {
            return false;
        }

        return PermissionEnum::tryFrom($attribute) !== null;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if ($this->isAdmin($user)) {
            return true;
        }

        return $this->hasPermission($user, $attribute);
    }
}

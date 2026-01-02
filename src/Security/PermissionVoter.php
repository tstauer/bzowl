<?php

namespace App\Security;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class PermissionVoter extends Voter
{
    public function __construct(public array $anonPermissions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        $permissions = [];
        foreach (PermissionEnum::cases() as $permissionCase) {
            $permissions[] = $permissionCase->value;
        }

        return in_array($attribute, $permissions, true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        // only apply anon permissions to not logged-in users
        if (!$user instanceof UserEntity) {
            return in_array($attribute, $this->anonPermissions, true);
        }

        return $user->hasPermission($attribute);
    }
}

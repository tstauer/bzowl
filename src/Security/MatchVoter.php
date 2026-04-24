<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\MatchEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class MatchVoter extends Voter
{
    use AnonVoterTrait;
    use AdminVoterTrait;

    public function __construct(protected array $anonPermissions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof MatchEntity;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if ($attribute === PermissionEnum::MATCH_VIEW->value) {
            return $this->hasPermission($user, $attribute);
        }

        // match changes require a logged-in user
        if (!$user instanceof UserEntity) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        return match ($attribute) {
            PermissionEnum::MATCH_CREATE->value,
            PermissionEnum::MATCH_EDIT->value,
            PermissionEnum::MATCH_DELETE->value => $user->hasPermission($attribute),
            default => false,
        };
    }
}

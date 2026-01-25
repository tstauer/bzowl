<?php

namespace App\Security;

use App\Entity\MessageEntity;
use App\Entity\UserEntity;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class MessageVoter extends Voter
{
    use AdminVoterTrait;

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof MessageEntity;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        // no anon messages allowed
        if (!$user instanceof UserEntity) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        return $user->hasPermission($attribute);
    }
}

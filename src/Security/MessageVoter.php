<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\MessageEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\MessageRecipientRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class MessageVoter extends Voter
{
    public function __construct(
        private readonly MessageRecipientRepository $recipientRepository,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof MessageEntity;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        // no anon messages allowed
        if (!$user instanceof UserEntity) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        // admins can *not* access other messages due to privacy concerns
        if (!$user->hasPermission($attribute)) {
            $vote?->addReason(sprintf('The user does not have the "%s" permission.', $attribute));

            return false;
        }

        // For viewing or deleting a specific message, verify the user is a recipient
        // whose copy has not been (soft-)deleted
        $allowed = match ($attribute) {
            PermissionEnum::MESSAGE_VIEW->value, PermissionEnum::MESSAGE_DELETE->value => $this->recipientRepository->findOneBy([
                'user' => $user,
                'message' => $subject,
                'isDeleted' => false,
            ]) !== null,
            default => true,
        };

        if (!$allowed) {
            $vote?->addReason('The user is not a recipient of this message, or the copy was deleted.');
        }

        return $allowed;
    }
}

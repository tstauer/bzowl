<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Dto\TeamMemberViewData;
use App\Dto\TeamViewData;
use App\Dto\UserViewData;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class AvatarExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('avatar_url', [$this, 'getAvatarUrl']),
        ];
    }

    public function getAvatarUrl(UserEntity|UserViewData|TeamMemberViewData|TeamEntity|TeamViewData $entity): ?string
    {
        $filename = $entity->avatarFilename;
        if ($filename !== null && $filename !== '') {
            return '/uploads/avatars/' . $filename;
        }

        return null;
    }
}

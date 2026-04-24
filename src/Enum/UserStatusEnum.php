<?php

declare(strict_types=1);

namespace App\Enum;

enum UserStatusEnum: string
{
    case ACTIVE = 'active';
    case DELETED = 'deleted';
    case LOGIN_DISABLED = 'disabled';

    public function requiredPermission(): PermissionEnum
    {
        return match ($this) {
            self::ACTIVE => PermissionEnum::USER_ENABLE,
            self::LOGIN_DISABLED => PermissionEnum::USER_DISABLE,
            self::DELETED => PermissionEnum::USER_DELETE,
        };
    }
}

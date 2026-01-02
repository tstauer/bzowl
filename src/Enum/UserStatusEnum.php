<?php

namespace App\Enum;

enum UserStatusEnum: string
{
    case ACTIVE = 'active';
    case DELETED = 'deleted';

    case LOGIN_DISABLED = 'login disabled';

    case BANNED = 'banned';
}

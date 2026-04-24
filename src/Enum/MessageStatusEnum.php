<?php

declare(strict_types=1);

namespace App\Enum;

enum MessageStatusEnum: string
{
    case UNREAD = 'unread';
    case READ = 'read';
}

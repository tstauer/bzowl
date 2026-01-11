<?php

namespace App\Enum;

enum MessageStatusEnum: string
{
    case UNREAD = 'unread';
    case READ = 'read';
}

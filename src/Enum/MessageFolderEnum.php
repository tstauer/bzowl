<?php

namespace App\Enum;

enum MessageFolderEnum: string
{
    case INBOX = 'inbox';
    case OUTBOX = 'outbox';
}

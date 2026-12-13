<?php

declare(strict_types=1);

namespace App\Enum;

/** The private messages a player chooses between for e-mails about them (docs/domain/messaging.md). */
enum MessageKindEnum: string
{
    // another player wrote to them by name
    case PERSONAL = 'personal';
    // another player wrote to their team
    case TEAM = 'team';
    // the website wrote it, such as a team invitation
    case AUTOMATIC = 'automatic';
}

<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;

/** Whom the player list shows, the choice "Show" beside its search. */
enum PlayerGroupEnum: string
{
    case ALL = 'all';
    case ON_TEAM = 'with';
    case WITHOUT_TEAM = 'without';

    public function label(): TranslatableMessage
    {
        return new TranslatableMessage('player.search.show_' . $this->value);
    }
}

<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\InvitationAcceptHintEnum;

/**
 * Why a player on a team cannot accept yet, and the way off their own team.
 */
final readonly class InvitationAcceptHintViewData
{
    public function __construct(
        public int $teamId,
        public string $teamName,
        public InvitationAcceptHintEnum $way,
        /** False: the sentence without a link, plus "Ask an admin …", never a link to "no access". */
        public bool $linkAllowed,
    ) {
    }
}

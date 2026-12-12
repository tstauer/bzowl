<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The states a team can be in. Exactly one holds at a time.
 *
 * This enum only names them. To ask whether a team is deactivated, read
 * TeamEntity::$isDeactivated; for active or inactive, ActivityScore::isCurrent().
 */
enum TeamStatusEnum: string
{
    /** Not deactivated, and played or was founded in the recent window. Ranked. */
    case ACTIVE = 'active';

    /** Not deactivated, without a recent match. Listed, not ranked. */
    case INACTIVE = 'inactive';

    /** Switched off by its captain or an admin: TeamEntity::$isDeactivated. */
    case DEACTIVATED = 'deactivated';
}

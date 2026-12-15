<?php

declare(strict_types=1);

namespace App\Enum;

enum PermissionEnum: string
{
    // roles
    case ROLE_ADMIN = 'ROLE_ADMIN';
    case ROLE_REFEREE = 'ROLE_REFEREE';
    case ROLE_VERIFIED = 'ROLE_VERIFIED';

    case ROLE_USER = 'ROLE_USER';

    // a game server that reports matches through the match API; never a person
    case ROLE_MATCH_SERVER = 'ROLE_MATCH_SERVER';

    // permissions
    case EDIT_STATIC_PAGES = 'allow_edit_static_pages';

    // server tracker
    case SERVER_ADD = 'allow_server_add';
    case SERVER_DELETE = 'allow_server_delete';
    case SERVER_EDIT = 'allow_server_edit';
    case SERVER_VIEW = 'allow_server_view';

    // team permissions
    case TEAM_VIEW = 'allow_team_view';
    case TEAM_CREATE = 'allow_team_create';
    case TEAM_JOIN = 'allow_team_join';
    case TEAM_LEAVE = 'allow_team_leave';
    case TEAM_REACTIVATE = 'allow_team_reactivate';
    case TEAM_INVITE_CREATE = 'allow_team_invite_create';
    case TEAM_INVITATION_VIEW = 'allow_team_invitation_view';
    case TEAM_INVITATION_ACCEPT = 'allow_team_invitation_accept';
    case TEAM_INVITATION_DECLINE = 'allow_team_invitation_decline';
    case TEAM_INVITATION_REVOKE = 'allow_team_invitation_revoke';
    // on the team the user captains
    case TEAM_CAPTAIN_EDIT = 'allow_team_captain_edit';
    case TEAM_CAPTAIN_DEACTIVATE = 'allow_team_captain_deactivate';
    case TEAM_CAPTAIN_DELETE = 'allow_team_captain_delete';
    // the captain always may, the permission alone grants nothing
    case TEAM_CAPTAIN_REMOVE_MEMBER = 'allow_team_captain_remove_member';
    // on every team
    case TEAM_ANY_EDIT = 'allow_team_any_edit';
    case TEAM_ANY_DEACTIVATE = 'allow_team_any_deactivate';
    case TEAM_ANY_DELETE = 'allow_team_any_delete';

    // user permissions
    case USER_VIEW = 'allow_user_view';
    case USER_EDIT = 'allow_user_edit';
    // change a username, e.g. an inappropriate one; no group holds it, so only admins may
    case USER_RENAME = 'allow_user_rename';
    case USER_ADMIN_COMMENTS = 'allow_user_admin_comments';
    case USER_DELETE = 'allow_user_delete';
    case USER_DISABLE = 'allow_user_disable';
    case USER_ENABLE = 'allow_user_enable';
    // ban from league matches and lift a ban early (docs/domain/users.md "Bans")
    case USER_BAN = 'allow_user_ban';

    // match permissions
    case MATCH_VIEW = 'allow_match_view';
    case MATCH_CREATE = 'allow_match_create';
    case MATCH_EDIT = 'allow_match_edit';
    case MATCH_DELETE = 'allow_match_delete';

    // season permissions
    case SEASON_VIEW = 'allow_season_view';

    // news permissions (legacy bz-owl names)
    case NEWS_ADD = 'allow_add_news';
    case NEWS_EDIT = 'allow_edit_news';
    case NEWS_DELETE = 'allow_delete_news';
    case NEWS_SET_AUTHOR = 'allow_set_different_news_author';

    // message permissions
    case MESSAGE_VIEW = 'allow_message_view';
    case MESSAGE_CREATE = 'allow_message_create';
    case MESSAGE_DELETE = 'allow_message_delete';
}

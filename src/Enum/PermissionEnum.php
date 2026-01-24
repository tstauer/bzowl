<?php

namespace App\Enum;

enum PermissionEnum: string
{
    // roles
    case ROLE_ADMIN = 'ROLE_ADMIN';
    case ROLE_REFEREE = 'ROLE_REFEREE';
    case ROLE_VERIFIED = 'ROLE_VERIFIED';

    case ROLE_USER = 'ROLE_USER';

    // permissions
    case EDIT_STATIC_PAGES = 'allow_edit_static_pages';

    // server tracker
    case ADD_SERVER_TRACKER = 'allow_add_servertracker';
    case DELETE_SERVER_TRACKER = 'allow_delete_servertracker';
    case EDIT_SERVER_TRACKER = 'allow_edit_servertracker';
    case VIEW_SERVER_TRACKER = 'allow_view_servertracker';

    // team permissions
    case TEAM_VIEW = 'allow_team_view';
    case TEAM_CREATE = 'allow_team_create';
    case TEAM_EDIT = 'allow_team_edit';
    case TEAM_DEACTIVATE = 'allow_team_deactivate';
    case TEAM_DELETE = 'allow_team_delete';
    case TEAM_REACTIVATE = 'allow_team_reactivate';

    // user permissions
    case USER_VIEW = 'allow_user_view';
    case USER_EDIT = 'allow_user_edit';
    case USER_DELETE = 'allow_user_delete';
    case USER_DISABLE = 'allow_user_disable';

    // message permissions
    case MESSAGE_VIEW = 'allow_message_view';
    case MESSAGE_CREATE = 'allow_message_create';
    case MESSAGE_DELETE = 'allow_message_delete';
}

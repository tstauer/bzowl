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

    case TEAM_VIEW = 'allow_team_view';
    case TEAM_CREATE = 'allow_team_create';
    case TEAM_EDIT = 'allow_team_edit';
    case TEAM_DELETE = 'allow_team_delete';
}

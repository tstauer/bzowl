<?php

namespace App\Enum;

enum PermissionEnum: string
{
    case ROLE_VERIFIED = 'ROLE_VERIFIED';
    case ROLE_REFEREE = 'ROLE_REFEREE';
    case ROLE_ADMIN = 'ROLE_ADMIN';

    // Static Pages
    case EDIT_STATIC_PAGES = 'allow_edit_static_pages';

    // server tracker
    case ADD_SERVER_TRACKER = 'allow_add_servertracker';
    case DELETE_SERVER_TRACKER = 'allow_delete_servertracker';
    case EDIT_SERVER_TRACKER = 'allow_edit_servertracker';
    case VIEW_SERVER_TRACKER = 'allow_view_servertracker';
}

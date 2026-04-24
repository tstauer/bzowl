# Domain: Messaging & CMS

## 1. Messaging System
An internal communication system for users and teams.

*   **Features:** Users can create, view, reply to, and delete messages.
*   **Rules:**
    *   A message is always written by a user.
    *   Recipients can be both users and teams (de-duplication logic must apply when sending).
    *   Users with message write permissions can reply.
    *   Admins **cannot** read other people's private messages.

## 2. Static Pages & CMS
A lightweight CMS for managing informational pages, news, or rules.

*   **Permissions:** Only administrators can manage static pages.
*   **Implementation Note:** Managed via a dedicated `StaticPagesEntity` Doctrine entity.

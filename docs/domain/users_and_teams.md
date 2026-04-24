# Domain: Users & Teams

## 1. Users
Users represent the players in the BZOWL league.

*   **Registration/Login:** Managed externally (BZFlag PhpBB system). Local user entities act as representations of these external identities.
*   **Profile:** Users have profiles detailing their team affiliations and match history.
*   **Management:** Admins can edit, disable, enable, and delete users.

## 2. Teams
Teams are groups of users competing in the league.

*   **Lifecycle:** Users can create teams. A team can be edited, deactivated, reactivated, or completely deleted.
*   **Membership:** Users can join or leave teams. A user can only be part of **one active league team at a time**.
*   **Invitations:** The system supports team invitations (create, view, revoke).
*   **Hierarchy:** There are no internal hierarchies within a team; all members are equal.
*   **Edge Cases (Future Elaboration):** Define behavior for deactivated teams (e.g., can they receive messages or match requests?).

# Domain: Matches & Servers

## 1. Matches & Match Results
A match is a competitive game between teams on a specific server.

*   **Creation & Editing:** Matches are scheduled and created by Referees or Admins.
*   **Result Submission:**
    *   *Manual:* Referees can enter match results manually.
    *   *Automated:* Game servers run plugins that submit match results automatically to the platform.
*   **Data Points:** Match data includes participating teams, scores/results, date, and the server.
*   **Automated Match Submission API:** A REST API must be provided for game server plugins to submit results.
    *   Requires access keys and rate limiting.
    *   *Note:* The adapter handling the API payload should reside in the Infrastructure/Integration layer.
*   **Conflict Resolution:** Needs business rules for handling conflicts between automated match results and manual entries.

## 2. Servers
Servers are the physical or virtual locations where matches take place and where automated match result plugins are installed.

*   **Management:** Admins can add, edit, view, and delete BZFlag game servers associated with the league.

import { Controller } from '@hotwired/stimulus';

/*
 * "You" and "Your team" in "Online now" (design/daylight README "Players:
 * 'Online now', each player once"). The loaded list is the same HTML for
 * everybody, each card with data-user-id and data-team-id; the account in the
 * header names the viewer and their team. The viewer's card says "You" in
 * place of the team, a teammate's card "Your team" after it. Visitors have no
 * account, so nothing is marked.
 */
export default class extends Controller {
    static values = { you: String, yourTeam: String };

    mark() {
        const account = document.querySelector('[data-viewer-id]');
        const viewerId = account?.dataset.viewerId;
        const teamId = account?.dataset.viewerTeamId;
        if (!viewerId) {
            return;
        }

        this.element.querySelectorAll('.online-player[data-user-id]').forEach((card) => {
            const team = card.querySelector('.online-player__team');
            if (!team || card.classList.contains('is-you') || team.querySelector('.your-team-label')) {
                return;
            }
            if (card.dataset.userId === viewerId) {
                card.classList.add('is-you');
                team.replaceChildren(this.label(this.youValue));
            } else if (teamId && card.dataset.teamId === teamId) {
                team.append(' ', this.label(this.yourTeamValue));
            }
        });
    }

    label(text) {
        const label = document.createElement('span');
        label.className = 'your-team-label';
        label.textContent = text;

        return label;
    }
}

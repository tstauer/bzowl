import { Controller } from '@hotwired/stimulus';

/*
 * "You" and "Your team" in "Online now" (design/daylight README "Players:
 * 'Online now', each player once"). The loaded list is the same HTML for
 * everybody, each card with data-user-id and data-team-id; the account in the
 * header names the viewer and their team. The viewer's card says "You" in
 * place of the team, a teammate's card "Your team" after it. Visitors have no
 * account, so nothing is marked.
 *
 * On a busy evening every group is closed behind a button in its heading
 * ("Online now: a busy evening"): the button opens and closes the list, a
 * search in the page that finds a name opens it by itself
 * (hidden="until-found") and the button follows, and the heading says how
 * many of the viewer's team are in it ("you and 1 of your team").
 */
export default class extends Controller {
    static values = { you: String, yourTeam: String, groupMates: String, groupYouAndMates: String, groupYou: String };

    connect() {
        this.onBeforeMatch = (event) => {
            const button = this.element.querySelector(`[aria-controls="${CSS.escape(event.target.id)}"]`);
            button?.setAttribute('aria-expanded', 'true');
        };
        this.element.addEventListener('beforematch', this.onBeforeMatch, true);
    }

    disconnect() {
        this.element.removeEventListener('beforematch', this.onBeforeMatch, true);
    }

    toggle(event) {
        const button = event.currentTarget;
        const people = document.getElementById(button.getAttribute('aria-controls'));
        const open = button.getAttribute('aria-expanded') !== 'true';
        button.setAttribute('aria-expanded', String(open));
        if (open) {
            people?.removeAttribute('hidden');
        } else {
            people?.setAttribute('hidden', 'until-found');
        }
    }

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

        this.element.querySelectorAll('.online-group__toggle').forEach((button) => {
            const people = document.getElementById(button.getAttribute('aria-controls'));
            const text = button.querySelector('.online-group__text');
            if (!people || !text || text.querySelector('.online-group__yours')) {
                return;
            }
            const you = people.querySelector(`.online-player[data-user-id="${CSS.escape(viewerId)}"]`) !== null;
            const mates = teamId
                ? [...people.querySelectorAll(`.online-player[data-team-id="${CSS.escape(teamId)}"]`)]
                    .filter((card) => card.dataset.userId !== viewerId).length
                : 0;
            const part = you && mates ? this.groupYouAndMatesValue
                : mates ? this.groupMatesValue
                    : you ? this.groupYouValue : '';
            if (!part) {
                return;
            }
            // The hidden comma keeps the group and the viewer's part apart when read aloud.
            const yours = document.createElement('span');
            yours.className = 'online-group__yours';
            const comma = document.createElement('span');
            comma.className = 'visually-hidden';
            comma.textContent = ',';
            yours.append(comma, ' ' + part.replace('{count}', String(mates)));
            text.append(yours);
        });
    }

    label(text) {
        const label = document.createElement('span');
        label.className = 'your-team-label';
        label.textContent = text;

        return label;
    }
}

import { Controller } from '@hotwired/stimulus';

/*
 * "You" and "Your team" in "Online now" (design/daylight README "Players:
 * 'Online now', each player once"). The loaded list is the same HTML for
 * everybody, each card with data-user-id and data-team-id; the account in the
 * header names the viewer and their team. The viewer's card says "You" in
 * place of the team, a teammate's card "Your team" after it. Visitors have no
 * account, so nothing is marked. A viewer alone online reads "Nobody else is
 * online right now" on top.
 *
 * On a busy evening every group is closed behind a button in its heading
 * ("Online now: a busy evening"): the button opens and closes the list, a
 * search in the page that finds a name opens it by itself
 * (hidden="until-found") and the button follows, and the heading says how
 * many of the viewer's team are in it ("you and 1 of your team").
 *
 * The list refreshes by itself (live_frame_controller.js). The new list is
 * prepared before it is put in, so nothing flickers: marked, and with the
 * groups open that were open, whatever the number of people now. The focus
 * stays on its card or button, or goes to the heading when that is gone.
 */
export default class extends Controller {
    static targets = ['onlyYou'];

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

    /** turbo:before-frame-render: the new list, not yet on the page. */
    prepare(event) {
        const old = event.target;
        const list = event.detail.newFrame;
        list.querySelectorAll('.online-group__toggle').forEach((button) => {
            const heading = button.closest('.online-group__title');
            const before = heading && old.querySelector(`#${CSS.escape(heading.id)}`);
            if (!before || before.querySelector('[aria-expanded="false"]')) {
                return;
            }
            button.setAttribute('aria-expanded', 'true');
            this.people(list, button)?.removeAttribute('hidden');
        });
        this.mark(list);

        const focused = old.contains(document.activeElement) ? document.activeElement : null;
        this.focus = focused && (focused.hasAttribute('aria-controls')
            ? `[aria-controls="${CSS.escape(focused.getAttribute('aria-controls'))}"]`
            : `a[href="${CSS.escape(focused.getAttribute('href') ?? '')}"]`);
    }

    /** turbo:frame-render: the new list stands on the page. */
    restoreFocus(event) {
        if (!this.focus) {
            return;
        }
        const target = event.target.querySelector(this.focus) ?? this.element.querySelector('h2');
        this.focus = null;
        target?.focus({ preventScroll: true });
    }

    people(root, button) {
        return root.querySelector(`#${CSS.escape(button.getAttribute('aria-controls'))}`);
    }

    mark(list) {
        const account = document.querySelector('[data-viewer-id]');
        const viewerId = account?.dataset.viewerId;
        const teamId = account?.dataset.viewerTeamId;
        if (!viewerId) {
            return;
        }

        // A server that counts players without naming them has a section too.
        const cards = list.querySelectorAll('.online-player');
        if (cards.length === 1 && cards[0].dataset.userId === viewerId
            && !list.querySelector('.online-group[aria-labelledby^="online-server-"], .online-players__empty')) {
            list.prepend(this.onlyYouTarget.content.cloneNode(true));
        }

        list.querySelectorAll('.online-player[data-user-id]').forEach((card) => {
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

        list.querySelectorAll('.online-group__toggle').forEach((button) => {
            const people = this.people(list, button);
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

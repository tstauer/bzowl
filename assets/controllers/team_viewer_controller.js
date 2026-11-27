import { Controller } from '@hotwired/stimulus';

/*
 * The per-viewer touches on the team page. The page is the same HTML for
 * everybody; two lazy frames say what is the viewer's (TeamController):
 *
 * - The actions frame carries data-team-viewer-id and data-team-can-remove
 *   on its root. The viewer's roster row gets a "You" label, and the Remove
 *   column shows for those who may remove members (the remove page checks
 *   that again).
 * - The invitations frame carries data-team-invitations="shown" or
 *   "hidden"; its section starts hidden and shows only when the viewer may
 *   see the invitations.
 * - When the invitations could not load, their own frame cannot say who may
 *   see them: the actions frame does (data-team-can-view-invitations), and
 *   only then does the section show its failed line.
 *
 * Runs on turbo:frame-load of either frame (they load independently) and on
 * live-frame:failed of the invitations section.
 */
export default class extends Controller {
    static targets = ['removeCell', 'invitations'];
    static values = { you: String };

    apply(event) {
        const frame = event.target;

        const viewer = frame.querySelector('[data-team-viewer-id]');
        if (viewer) {
            this.markYou(viewer.dataset.teamViewerId);
            const canRemove = viewer.dataset.teamCanRemove === '1';
            this.removeCellTargets.forEach((cell) => {
                cell.hidden = !canRemove;
            });
            this.canViewInvitations = viewer.dataset.teamCanViewInvitations === '1';
            this.showFailedInvitations();
        }

        const invitations = frame.querySelector('[data-team-invitations]');
        if (invitations && this.hasInvitationsTarget) {
            this.invitationsFailed = false;
            this.invitationsTarget.hidden = invitations.dataset.teamInvitations !== 'shown';
        }
    }

    failed(event) {
        if (this.hasInvitationsTarget && event.target === this.invitationsTarget) {
            this.invitationsFailed = true;
            this.showFailedInvitations();
        }
    }

    showFailedInvitations() {
        if (this.invitationsFailed && this.canViewInvitations && this.hasInvitationsTarget) {
            this.invitationsTarget.hidden = false;
        }
    }

    markYou(viewerId) {
        this.element.querySelectorAll('.roster .your-team-label').forEach((label) => label.remove());
        if (!viewerId) {
            return;
        }

        const row = this.element.querySelector(`.roster tr[data-member-id="${CSS.escape(viewerId)}"]`);
        const cell = row?.querySelector('.roster__player');
        if (cell) {
            const label = document.createElement('span');
            label.className = 'your-team-label';
            label.textContent = this.youValue;
            cell.append(' ', label);
        }
    }
}

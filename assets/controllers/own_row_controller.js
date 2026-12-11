import { Controller } from '@hotwired/stimulus';

/*
 * Marks the viewer's own row in a table of players (design/daylight README
 * "Players: the own row"): the bar and a "You" label after the name. The table
 * is the same HTML for everybody, each row with data-user-id; the account in
 * the header names the viewer (data-viewer-id). Visitors have no account, so
 * nothing is marked.
 */
export default class extends Controller {
    static values = { label: String };

    connect() {
        this.element.querySelectorAll('tr.is-you').forEach((row) => {
            row.classList.remove('is-you');
            row.querySelector('.your-team-label')?.remove();
        });

        const viewerId = document.querySelector('[data-viewer-id]')?.dataset.viewerId;
        if (!viewerId) {
            return;
        }

        const row = this.element.querySelector(`tbody tr[data-user-id="${CSS.escape(viewerId)}"]`);
        const name = row?.querySelector('.col-player a');
        if (!name) {
            return;
        }
        row.classList.add('is-you');
        const label = document.createElement('span');
        label.className = 'your-team-label';
        label.textContent = this.labelValue;
        name.after(' ', label);
    }
}

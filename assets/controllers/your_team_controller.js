import { Controller } from '@hotwired/stimulus';

/*
 * Marks the viewer's own team in "Latest results" on the home page. The
 * results are the same HTML for everybody; the lazy "Your team" frame says
 * which team is the viewer's (data-your-team-id on its root). Once that frame
 * has loaded, every row with that data-team-id gets the class is-your-team
 * and a "Your team" label (Daylight: tangerine means "you / here / act").
 */
export default class extends Controller {
    static values = { label: String };

    mark(event) {
        const root = event.target.querySelector('[data-your-team-id]');
        const teamId = root ? root.dataset.yourTeamId : '';

        this.element.querySelectorAll('.is-your-team').forEach((row) => {
            row.classList.remove('is-your-team');
            row.querySelector('.your-team-label')?.remove();
        });

        if (!teamId) {
            return;
        }

        this.element.querySelectorAll(`tr[data-team-id="${CSS.escape(teamId)}"]`).forEach((row) => {
            row.classList.add('is-your-team');
            const cell = row.querySelector('.match-table__team');
            if (cell) {
                const label = document.createElement('span');
                label.className = 'your-team-label';
                label.textContent = this.labelValue;
                cell.append(' ', label);
            }
        });
    }
}

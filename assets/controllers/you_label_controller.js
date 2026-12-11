import { Controller } from '@hotwired/stimulus';

/**
 * Shows the "You" label on the viewer's own page: the HTML names whose page it
 * is, the account in the header who is looking (data-viewer-id).
 *
 * @property {HTMLElement} element
 */
export default class extends Controller {
    static values = { userId: String };

    connect() {
        this.element.hidden = document.querySelector('[data-viewer-id]')?.dataset.viewerId !== this.userIdValue;
    }
}

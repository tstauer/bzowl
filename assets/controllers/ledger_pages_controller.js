import { Controller } from '@hotwired/stimulus';

/**
 * The pages of the rating list on the team page (docs/design/daylight.md
 * "Rating ledger pages"): a choice of rows or a page link loads only the list,
 * in its Turbo frame.
 *
 * - The choice goes as a link into the frame, not as a form: a form on its way
 *   locks the page's other forms (assets/submitting.js).
 * - The rows stay while the list loads, and when it fails; then the choice
 *   goes back to the rows shown, and a notice offers "Try again". Nothing
 *   loads again by itself.
 * - The choice stands outside the frame and keeps the focus; after a page
 *   link, which the frame replaced, the focus goes to the list's caption. The
 *   status line says once, in words, what loaded.
 *
 * @property {HTMLElement} element
 */
export default class extends Controller {
    static targets = ['choice', 'frame', 'list', 'notice', 'status'];
    static values = { failed: String };

    connect() {
        // A page from Turbo's cache may hold a choice whose list never came.
        this.showRows();
        this.noticeTarget.hidden = true;
        this.say('');
    }

    disconnect() {
        cancelAnimationFrame(this.saying);
    }

    choose() {
        // The address as it is now: the match list above may have changed it.
        const url = new URL(window.location.href);
        url.searchParams.set('ledger_rows', this.choiceTarget.value);
        url.searchParams.delete('ledger_page');
        url.hash = '';
        this.load(url.href);
    }

    retry() {
        this.load(this.requestedUrl);
    }

    load(url) {
        const link = document.createElement('a');
        link.href = url;
        link.dataset.turboFrame = this.frameTarget.id;
        link.hidden = true;
        this.element.append(link);
        link.click();
        link.remove();
    }

    // turbo:before-fetch-request, for a choice and a page link alike.
    requested(event) {
        this.requestedUrl = String(event.detail.url);
        this.say('');
    }

    // turbo:frame-load
    loaded() {
        const active = document.activeElement;
        const lost = !active || active === document.body || this.noticeTarget.contains(active);
        this.noticeTarget.hidden = true;
        this.showRows();
        if (lost) {
            const page = new URL(this.requestedUrl).searchParams.has('ledger_page');
            (page ? this.frameTarget.querySelector('caption') : this.choiceTarget)?.focus();
        }
        this.say(this.listTarget.dataset.ledgerPagesStatus);
    }

    // turbo:frame-missing, an answer without the list, whose page Turbo would
    // put in its place; turbo:fetch-request-error, no answer.
    failed(event) {
        event.preventDefault();
        this.showRows();
        this.noticeTarget.hidden = false;
        this.say(this.failedValue);
    }

    // The choice of the rows that stand in the list.
    showRows() {
        this.choiceTarget.value = this.listTarget.dataset.rows;
    }

    // Emptied first, so the same words are said again.
    say(text) {
        cancelAnimationFrame(this.saying);
        this.statusTarget.textContent = '';
        if (text) {
            this.saying = requestAnimationFrame(() => {
                this.statusTarget.textContent = text;
            });
        }
    }
}

import { Controller } from '@hotwired/stimulus';

/*
 * The preview beside a Markdown field: a team's description (design/daylight
 * README "Team edit: the preview follows the typing") and the league's own
 * texts (pages/static_edit.html.twig). The box is hidden in the HTML; this
 * shows it and fills it with what the preview route renders
 * (TeamController::descriptionPreview, StaticPageController::preview, each
 * the code that saves the text), at once
 * and again after each pause in typing. A newer answer replaces an older one;
 * a failed load shows its line with "Try again".
 */
const PAUSE_MS = 400;

export default class extends Controller {
    static targets = ['input', 'box', 'body', 'failed'];
    static values = { url: String };

    connect() {
        this.boxTarget.hidden = false;
        this.refresh();
    }

    disconnect() {
        clearTimeout(this.timer);
        this.request?.abort();
    }

    schedule() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.refresh(), PAUSE_MS);
    }

    async refresh() {
        clearTimeout(this.timer);
        this.request?.abort();
        const request = new AbortController();
        this.request = request;

        const body = new FormData();
        body.append('text', this.inputTarget.value);
        try {
            const response = await fetch(this.urlValue, { method: 'POST', body, signal: request.signal });
            // A redirect (to the login page, say) is no preview: never show that page in the box.
            if (!response.ok || response.redirected) {
                throw new Error(`Preview answered ${response.status}`);
            }
            const html = await response.text();
            if (this.request !== request) {
                return;
            }
            // WebKit scrolls a box back to its start when its inside is replaced.
            const { scrollTop, scrollLeft } = this.bodyTarget;
            this.bodyTarget.innerHTML = html;
            this.bodyTarget.scrollTo({ top: scrollTop, left: scrollLeft, behavior: 'instant' });
            this.failedTarget.hidden = true;
        } catch (error) {
            if (request.signal.aborted) {
                return;
            }
            // An older preview would pass for the current text.
            this.bodyTarget.replaceChildren();
            this.failedTarget.hidden = false;
        }
    }
}

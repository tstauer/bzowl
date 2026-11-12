import { Controller } from '@hotwired/stimulus';

/*
 * The unread count at the envelope in the header (docs/design/daylight.md
 * "Mobile"). The page carries the envelope without a number, the same for
 * every signed-in player; its Turbo frame loads the count (the user,
 * 2026-11-12):
 *
 * - every 5 minutes, only while the tab is visible; a tab shown again loads
 *   at once when its last check is 5 minutes old or more;
 * - a failed load (an answer without the frame: a server error, the login
 *   page; or no answer at all) shows the grey "?" from the template; the next
 *   check tries again, there is no "Try again";
 * - nothing is announced: the link's name carries the count.
 *
 * A page restored from Turbo's cache brings an old count, so it loads again.
 * The timer and the listener go on disconnect, so a cached page never counts
 * twice.
 */
export default class extends Controller {
    static targets = ['frame', 'unknown'];
    static values = { interval: { type: Number, default: 5 * 60 * 1000 } };

    connect() {
        this.onMissing = (event) => {
            event.preventDefault();
            this.showUnknown();
        };
        this.onRequestError = () => this.showUnknown();
        this.onVisibility = () => this.visibilityChanged();

        this.frameTarget.addEventListener('turbo:frame-missing', this.onMissing);
        this.frameTarget.addEventListener('turbo:fetch-request-error', this.onRequestError);
        document.addEventListener('visibilitychange', this.onVisibility);

        if (this.frameTarget.hasAttribute('complete')) {
            this.refresh();
        } else {
            // The frame loads by itself on connect.
            this.checkedAt = Date.now();
            this.schedule(this.intervalValue);
        }
    }

    disconnect() {
        clearTimeout(this.timer);
        this.frameTarget.removeEventListener('turbo:frame-missing', this.onMissing);
        this.frameTarget.removeEventListener('turbo:fetch-request-error', this.onRequestError);
        document.removeEventListener('visibilitychange', this.onVisibility);
    }

    refresh() {
        this.checkedAt = Date.now();
        this.frameTarget.reload();
        this.schedule(this.intervalValue);
    }

    schedule(delay) {
        clearTimeout(this.timer);
        if (document.hidden) {
            return;
        }
        this.timer = setTimeout(() => this.refresh(), delay);
    }

    visibilityChanged() {
        if (document.hidden) {
            clearTimeout(this.timer);
            return;
        }
        const age = Date.now() - this.checkedAt;
        if (age >= this.intervalValue) {
            this.refresh();
        } else {
            this.schedule(this.intervalValue - age);
        }
    }

    showUnknown() {
        this.frameTarget.replaceChildren(this.unknownTarget.content.cloneNode(true));
        this.frameTarget.removeAttribute('busy');
        this.frameTarget.removeAttribute('aria-busy');
    }
}

import { Controller } from '@hotwired/stimulus';
import { forget, recall, remember } from '../lib/unread_count.js';

/*
 * The unread count at the envelope in the header (docs/design/daylight.md
 * "Mobile"). The page carries the envelope without a number, the same for
 * every signed-in player. The browser adds the count it remembers
 * (assets/lib/unread_count.js) before the page is painted, so the number does
 * not flash from page to page:
 *
 * - it asks the server when the count is 5 minutes old, and only while the tab
 *   is visible; a tab shown again asks at once when its last check is that old.
 *   Until the answer is there, the remembered number stays;
 * - the message pages bring the count along ("known"): reading or deleting a
 *   message changes it, and no old number may stay then;
 * - a failed check (a server error, or no answer at all) shows a grey "?"; the
 *   next check tries again, there is no "Try again";
 * - when the login has ended (401), the number goes;
 * - nothing is announced: the link's name carries the count.
 *
 * The account in the header says who is looking (data-viewer-id). The answer
 * may be for somebody else, who logged in meanwhile in another tab: this page
 * then shows no number.
 */
export default class extends Controller {
    static targets = ['badge'];
    static values = {
        url: String,
        known: Object,
        noneLabel: String,
        unreadLabel: String,
        unknownLabel: String,
        interval: { type: Number, default: 5 * 60 * 1000 },
    };

    connect() {
        this.viewerId = document.querySelector('[data-viewer-id]')?.dataset.viewerId;
        this.onVisibility = () => this.update();
        document.addEventListener('visibilitychange', this.onVisibility);

        if (this.hasKnownValue) {
            remember(this.knownValue);
            // Turbo's copy of this page must not bring the count back later.
            this.element.removeAttribute('data-inbox-count-known-value');
        }
        this.checkedAt = recall(this.viewerId)?.checkedAt ?? 0;
        this.update();
    }

    disconnect() {
        clearTimeout(this.timer);
        this.request?.abort();
        document.removeEventListener('visibilitychange', this.onVisibility);
    }

    /** Shows what is known by now, and asks when that is too old. */
    update() {
        clearTimeout(this.timer);
        this.showRemembered();
        if (document.hidden) {
            return;
        }
        const age = Date.now() - this.checkedAt;
        // Below 0: the computer's clock was set back.
        if (age < 0 || age >= this.intervalValue) {
            this.check();
        } else {
            this.timer = setTimeout(() => this.update(), this.intervalValue - age);
        }
    }

    async check() {
        this.checkedAt = Date.now();
        this.timer = setTimeout(() => this.update(), this.intervalValue);

        this.request?.abort();
        this.request = new AbortController();
        const { signal } = this.request;
        try {
            const response = await fetch(this.urlValue, { signal });
            if (response.status === 401) {
                forget();
                this.show(this.noneLabelValue);
                return;
            }
            if (!response.ok) {
                throw new Error(`The unread count answered ${response.status}.`);
            }
            remember(await response.json());
            this.show(this.noneLabelValue);
            this.showRemembered();
        } catch {
            if (!signal.aborted) {
                forget();
                this.show(this.unknownLabelValue, '?', true);
            }
        }
    }

    showRemembered() {
        const count = recall(this.viewerId)?.count;
        if (count > 0) {
            this.show(this.unreadLabelValue.replace('{count}', count), count > 99 ? '99+' : String(count));
        } else if (count === 0 || !this.unknown) {
            this.show(this.noneLabelValue);
        }
    }

    /** The "?" stays until a check succeeds. */
    get unknown() {
        return this.badgeTarget.classList.contains('site-header__count--unknown');
    }

    show(label, text = '', unknown = false) {
        this.element.setAttribute('aria-label', label);
        this.badgeTarget.textContent = text;
        this.badgeTarget.hidden = text === '';
        this.badgeTarget.classList.toggle('site-header__count--unknown', unknown);
    }
}

import { Controller } from '@hotwired/stimulus';

/*
 * The status on a player's page after "Invite to team", while the worker
 * makes the invitation in the background (design/daylight "Invitations:
 * while the invitation is on its way"). The frame loads the notice; this
 * loads it again until the answer is final:
 *
 * - after 3, 5, 10 and 15 seconds, then every 30; the server says when it is
 *   late and stops after 15 minutes ("none"), from the signed time of the
 *   press, so the browser's clock never decides;
 * - only while the tab is visible; a tab shown again checks at once;
 * - "sent", "refused" and "none" are final: no more checks;
 * - an answer in the same state is not shown, so a screen reader hears only
 *   changes; a failed check keeps the notice and the next one goes ahead,
 *   for 15 minutes at most, as the server would by then say nothing;
 * - a refusal is an alert of its own: the frame stops being a status then,
 *   or screen readers would say it twice;
 * - "Check again" checks now and starts the 30 seconds over. It says
 *   "Checking…" at once, for a second at least when nothing changed, as
 *   nothing else shows then that the press arrived. It stays a button, so a check
 *   without an answer can be started again;
 * - when the focus was inside the notice, it moves to the new title.
 *
 * A page restored from Turbo's cache shows an old notice, so it checks at
 * once. The timer and the listeners go on disconnect.
 */
const FINAL = ['sent', 'refused', 'none'];
const GIVE_UP_AFTER = 15 * 60 * 1000;
const CHECKING_FOR_AT_LEAST = 1000;

export default class extends Controller {
    static targets = ['frame', 'said'];
    static values = {
        delays: { type: Array, default: [3000, 5000, 10000, 15000] },
        interval: { type: Number, default: 30000 },
    };

    connect() {
        this.checks = 0;
        this.until = Date.now() + GIVE_UP_AFTER;
        this.onBeforeRender = (event) => this.beforeRender(event);
        this.onLoad = () => this.loaded();
        this.onFailed = () => this.next();
        this.onMissing = (event) => {
            // A server error or the login page: keep the notice, try again later.
            event.preventDefault();
            this.next();
        };
        this.onVisibility = () => this.visibilityChanged();
        this.onBeforeCache = () => {
            clearTimeout(this.timer);
            this.hideChecking();
        };

        this.frameTarget.addEventListener('turbo:before-frame-render', this.onBeforeRender);
        this.frameTarget.addEventListener('turbo:frame-load', this.onLoad);
        this.frameTarget.addEventListener('turbo:fetch-request-error', this.onFailed);
        this.frameTarget.addEventListener('turbo:frame-missing', this.onMissing);
        document.addEventListener('visibilitychange', this.onVisibility);
        document.addEventListener('turbo:before-cache', this.onBeforeCache);

        // From Turbo's cache the frame is complete and would not load again;
        // the short schedule still applies.
        if (this.frameTarget.hasAttribute('complete')) {
            this.reload();
        }
    }

    disconnect() {
        clearTimeout(this.timer);
        clearTimeout(this.hiding);
        this.frameTarget.removeEventListener('turbo:before-frame-render', this.onBeforeRender);
        this.frameTarget.removeEventListener('turbo:frame-load', this.onLoad);
        this.frameTarget.removeEventListener('turbo:fetch-request-error', this.onFailed);
        this.frameTarget.removeEventListener('turbo:frame-missing', this.onMissing);
        document.removeEventListener('visibilitychange', this.onVisibility);
        document.removeEventListener('turbo:before-cache', this.onBeforeCache);
    }

    // "Check again": now, then every 30 seconds.
    check({ currentTarget }) {
        this.checks = Math.max(this.checks, this.delaysValue.length);
        this.showChecking(currentTarget);
        this.reload();
    }

    showChecking(button) {
        clearTimeout(this.hiding);
        this.checkingSince = Date.now();
        button.dataset.busy = '';
        this.saidTarget.textContent = button.querySelector('.btn__busy').textContent.trim();
    }

    hideChecking() {
        clearTimeout(this.hiding);
        this.checkingSince = null;
        delete this.frameTarget.querySelector('[data-busy]')?.dataset.busy;
        this.saidTarget.textContent = '';
    }

    reload() {
        clearTimeout(this.timer);
        this.frameTarget.reload();
    }

    get state() {
        return this.frameTarget.querySelector('[data-state]')?.dataset.state;
    }

    beforeRender(event) {
        const next = event.detail.newFrame.querySelector('[data-state]')?.dataset.state;
        if (next !== undefined && next === this.state) {
            event.detail.render = () => {};
            return;
        }
        this.focusInside = this.frameTarget.contains(document.activeElement);
        if (next === 'refused') {
            this.frameTarget.removeAttribute('role');
        }
    }

    loaded() {
        if (this.focusInside) {
            this.focusInside = false;
            this.frameTarget.querySelector('.alert__title')?.focus();
        }
        this.next();
    }

    next() {
        clearTimeout(this.timer);
        if (this.checkingSince) {
            clearTimeout(this.hiding);
            this.hiding = setTimeout(() => this.hideChecking(), this.checkingSince + CHECKING_FOR_AT_LEAST - Date.now());
        }
        if (FINAL.includes(this.state) || document.hidden || Date.now() >= this.until) {
            return;
        }
        const delay = this.delaysValue[this.checks] ?? this.intervalValue;
        this.checks += 1;
        this.timer = setTimeout(() => this.reload(), delay);
    }

    visibilityChanged() {
        if (document.hidden) {
            clearTimeout(this.timer);
        } else if (!FINAL.includes(this.state) && Date.now() < this.until) {
            this.reload();
        }
    }
}

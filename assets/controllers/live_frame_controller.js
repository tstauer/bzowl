import { Controller } from '@hotwired/stimulus';
import { howLong } from '../lib/local_time.js';

const MINUTE = 60_000;

/*
 * A part that loads after the page in a lazy Turbo frame, saying only what
 * the page knows (docs/design/daylight.md "Lazy parts"). Wraps the
 * <turbo-frame>, the <template>s of the failed line and of "Loading…", and a
 * hidden status line (templates/components/live_part_states.html.twig).
 *
 * - "Loading…" shows only while Turbo marks the frame busy (CSS), so it never
 *   stays when nothing loads any more. A part without a loading line in its
 *   HTML (the team head) shows nothing on its first load.
 * - Every failure gets the same line, without a reason: a response without
 *   the matching frame (a server error page, the login page after the
 *   session ended: turbo:frame-missing, whose page Turbo would otherwise put
 *   in place of the whole page), a request that did not get through
 *   (turbo:fetch-request-error: offline, or a server out of reach; the page
 *   cannot tell which), and a request that ended with nothing to show (an
 *   empty or non-HTML answer: Turbo fires no event, only busy ends).
 * - A part may name the reason when the browser reports no connection (an
 *   "offline" template): a failed load while navigator.onLine is false shows
 *   that line instead. Nothing loads by itself when the connection returns;
 *   only "Try again" does (design/daylight README "Online now: without a
 *   connection").
 * - A part may keep what it loaded when the connection is lost or a later load
 *   fails (a "stale" line outside the frame, its words per reason in
 *   "staleText", with a place for the age, "staleAge"): the line counts how
 *   old the content is, by the clock alone, and stays until "Try again" loads.
 *   The content says how old it was on arrival in data-updated-minutes, so the
 *   browser's clock need not match the server's; an element in it with
 *   data-live-frame-updated, "Updated {minutes} min ago", counts on
 *   (design/daylight README "Online now: when the connection is lost").
 * - Such a part may refresh by itself ("refreshEvery", in milliseconds), only
 *   while the tab is visible; a tab shown again loads at once when it is due.
 *   Not while the stale line shows. Nothing is announced (design/daylight
 *   README "Online now: it refreshes by itself").
 * - "Try again" loads the frame again, eagerly: it is in view already. The
 *   focus goes to the part's heading, where "Loading…" follows. A failed
 *   retry is said once in the status line; a success says nothing.
 */
export default class extends Controller {
    static targets = ['frame', 'error', 'offline', 'loading', 'status', 'stale', 'staleText', 'staleAge'];
    static values = { focus: String, retryFailed: String, refreshEvery: Number };

    connect() {
        this.settled = false;
        this.retried = false;

        this.onLoad = (event) => this.ownFrame(event) && this.settle();
        this.onMissing = (event) => {
            if (!this.ownFrame(event)) {
                return;
            }
            event.preventDefault();
            this.fail();
        };
        this.onRequestError = (event) => this.ownFrame(event) && this.fail();

        const frame = this.frameTarget;
        frame.addEventListener('turbo:frame-load', this.onLoad);
        frame.addEventListener('turbo:frame-missing', this.onMissing);
        frame.addEventListener('turbo:fetch-request-error', this.onRequestError);

        // Turbo sets busy for each request and removes it after the events
        // that decide its end; busy gone without one of them: nothing came.
        this.observer = new MutationObserver(() => {
            if (frame.hasAttribute('busy')) {
                this.settled = false;
            } else if (!this.settled) {
                this.fail();
            }
        });
        this.observer.observe(frame, { attributes: true, attributeFilter: ['busy'] });

        if (this.hasStaleTarget) {
            this.onOffline = () => this.showStale('offline');
            this.onVisibility = () => document.hidden || this.tick();
            window.addEventListener('offline', this.onOffline);
            document.addEventListener('visibilitychange', this.onVisibility);
            this.counting = setInterval(() => this.tick(), MINUTE);
            // A page from Turbo's cache comes back with its list, and maybe its line.
            if (!navigator.onLine) {
                this.showStale('offline');
            } else if (this.element.dataset.updatedAt) {
                this.tick();
            }
        }
    }

    disconnect() {
        this.observer.disconnect();
        this.frameTarget.removeEventListener('turbo:frame-load', this.onLoad);
        this.frameTarget.removeEventListener('turbo:frame-missing', this.onMissing);
        this.frameTarget.removeEventListener('turbo:fetch-request-error', this.onRequestError);
        clearTimeout(this.saying);
        clearInterval(this.counting);
        window.removeEventListener('offline', this.onOffline);
        document.removeEventListener('visibilitychange', this.onVisibility);
    }

    retry() {
        const frame = this.frameTarget;
        if (this.isStale()) {
            // The list and its line stay until the new list is there.
            if (!frame.hasAttribute('busy')) {
                this.retried = true;
                this.say('');
                document.querySelector(this.focusValue)?.focus();
                frame.reload();
            }
            return;
        }
        this.retried = true;
        this.say('');

        frame.replaceChildren(this.loadingTarget.content.cloneNode(true));

        // The pressed button is gone; the heading keeps the reader's place.
        document.querySelector(this.focusValue)?.focus();

        // A frame that failed on the network never counted as loaded, so a
        // lazy frame would wait for the viewport again; eager loads it now.
        // A frame that got an answer is marked complete and needs reload().
        const complete = frame.hasAttribute('complete');
        frame.loading = 'eager';
        if (complete) {
            frame.reload();
        }
    }

    ownFrame(event) {
        return event.target === this.frameTarget;
    }

    settle() {
        this.settled = true;
        this.retried = false;
        this.say('');
        if (this.hasStaleTarget) {
            const minutes = Number(this.frameTarget.querySelector('[data-updated-minutes]')?.dataset.updatedMinutes ?? 0);
            // On the element, so a page from Turbo's cache still knows it.
            this.element.dataset.updatedAt = String(Date.now() - minutes * MINUTE);
            this.element.dataset.loadedAt = String(Date.now());
            this.staleTarget.hidden = true;
            // Minutes count from here, so a refresh comes when it is due.
            clearInterval(this.counting);
            this.counting = setInterval(() => this.tick(), MINUTE);
            // Lost while the answer was being put in place: no event follows.
            if (!navigator.onLine) {
                this.showStale('offline');
            }
        }
    }

    isStale() {
        return this.hasStaleTarget && !this.staleTarget.hidden;
    }

    // Each minute, and when the tab is shown again.
    tick() {
        if (!this.element.dataset.updatedAt) {
            return;
        }
        if (this.isStale()) {
            this.countStale();
            return;
        }
        // A second's grace: a timer and the clock may differ a little.
        const due = Number(this.element.dataset.loadedAt) + this.refreshEveryValue - 1_000;
        if (this.refreshEveryValue > 0 && !document.hidden && Date.now() >= due) {
            this.refresh();
            return;
        }
        this.countUpdated();
    }

    refresh() {
        if (!this.frameTarget.hasAttribute('busy')) {
            this.frameTarget.reload();
        }
    }

    countUpdated() {
        const updated = this.frameTarget.querySelector('[data-live-frame-updated]');
        const minutes = Math.floor((Date.now() - Number(this.element.dataset.updatedAt)) / MINUTE);
        if (updated && minutes > 0) {
            updated.textContent = updated.dataset.liveFrameUpdated.replace('{minutes}', String(minutes));
        }
    }

    showStale(reason) {
        if (!this.element.dataset.updatedAt) {
            return;
        }
        this.staleTextTargets.forEach((text) => {
            text.hidden = text.dataset.reason !== reason;
        });
        this.countStale();
        this.staleTarget.hidden = false;
    }

    countStale() {
        const updated = new Date(Number(this.element.dataset.updatedAt));
        const time = document.createElement('time');
        // The server's way to write an instant, "2026-09-26T19:30:00+00:00".
        time.dateTime = `${updated.toISOString().slice(0, 19)}+00:00`;
        time.textContent = howLong(updated);
        this.staleAgeTargets.forEach((age) => age.replaceChildren(time.cloneNode(true)));
    }

    fail() {
        this.settled = true;
        if (this.hasStaleTarget && this.element.dataset.updatedAt) {
            // What loaded before is still mostly right: it stays, with its age.
            this.showStale(navigator.onLine ? 'failed' : 'offline');
        } else {
            const line = this.hasOfflineTarget && !navigator.onLine ? this.offlineTarget : this.errorTarget;
            this.frameTarget.replaceChildren(line.content.cloneNode(true));
        }
        this.frameTarget.removeAttribute('busy');
        this.frameTarget.removeAttribute('aria-busy');
        if (this.retried) {
            this.say(this.retryFailedValue);
        }
        this.dispatch('failed');
    }

    // Emptied first and written a moment later: some screen readers skip a
    // status whose text has not changed.
    say(text) {
        clearTimeout(this.saying);
        this.statusTarget.textContent = '';
        if (text) {
            this.saying = setTimeout(() => {
                this.statusTarget.textContent = text;
            }, 100);
        }
    }
}

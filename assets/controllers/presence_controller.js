import { Controller } from '@hotwired/stimulus';

/*
 * Presence heartbeat for logged-in players ("Online now" on the player list).
 * Pings the server right away and then every minute, but only while the tab
 * is visible: a tab in the background stops counting as online once the
 * server-side window (presence.online_window) has passed. Uses the Beacon API
 * — fire and forget, no response handling, independent of page caching.
 */
export default class extends Controller {
    static values = {
        url: String,
        interval: { type: Number, default: 60000 },
    };

    connect() {
        this.onVisibilityChange = () => this.sync();
        document.addEventListener('visibilitychange', this.onVisibilityChange);
        this.sync();
    }

    disconnect() {
        document.removeEventListener('visibilitychange', this.onVisibilityChange);
        this.stop();
    }

    sync() {
        if (document.visibilityState === 'visible') {
            this.ping();
            this.start();
        } else {
            this.stop();
        }
    }

    start() {
        this.stop();
        this.timer = setInterval(() => this.ping(), this.intervalValue);
    }

    stop() {
        if (this.timer) {
            clearInterval(this.timer);
            this.timer = null;
        }
    }

    ping() {
        if (navigator.sendBeacon && navigator.sendBeacon(this.urlValue)) {
            return;
        }

        // No Beacon API (or the browser refused to queue it): same request via fetch.
        fetch(this.urlValue, { method: 'POST', keepalive: true, credentials: 'same-origin' }).catch(() => {});
    }
}

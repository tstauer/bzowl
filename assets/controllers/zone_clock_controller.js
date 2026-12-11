import { Controller } from '@hotwired/stimulus';
import { isValidZone, localClock } from '../lib/local_time.js';

/**
 * The time where a player is now ("22:00 UTC+2 for them now"), written by the
 * browser and kept going: a time in the page's HTML would soon be wrong.
 * Hidden without JavaScript and for a zone the browser does not know.
 *
 * @property {HTMLElement} element
 */
export default class extends Controller {
    // text: the words around the time, with "{time}" in its place.
    static values = { zone: String, text: String };

    connect() {
        this.show = this.show.bind(this);
        // A hidden tab runs its timers late; it is right again when looked at.
        document.addEventListener('visibilitychange', this.show);
        this.show();
    }

    disconnect() {
        document.removeEventListener('visibilitychange', this.show);
        clearTimeout(this.timer);
    }

    zoneValueChanged(zone, before) {
        if (before !== undefined) {
            this.show();
        }
    }

    show() {
        clearTimeout(this.timer);
        const known = isValidZone(this.zoneValue);
        this.element.hidden = !known;
        if (!known) {
            return;
        }
        this.element.textContent = this.textValue.replace('{time}', localClock(new Date(), this.zoneValue));
        this.timer = setTimeout(this.show, 60_000 - (Date.now() % 60_000));
    }
}

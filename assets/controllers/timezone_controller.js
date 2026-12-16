import { Controller } from '@hotwired/stimulus';
import { isUtc, viewerTimeZone, zoneLabel, zoneName } from '../lib/local_time.js';

/**
 * Names the zone all times on the page are shown in ("Europe / Berlin (UTC+2)"), so a
 * converted time is never mistaken for UTC. The server writes "UTC", which stays
 * true without JavaScript.
 *
 * @property {HTMLElement} element
 */
export default class extends Controller {
    connect() {
        const zone = viewerTimeZone();
        this.element.textContent = isUtc(zone) ? 'UTC' : `${zoneName(zone)} (${zoneLabel(zone)})`;
    }
}

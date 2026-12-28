import { Controller } from '@hotwired/stimulus';
import { localParts, viewerTimeZone, writtenParts } from '../lib/local_time.js';

/* stimulusFetch: 'lazy' */

// Arrow keys choose every length they pass; only the last one is said.
const PAUSE_MS = 500;

// The end of each length, as BanLengthEnum::endsAt() counts it. Keep both in step.
const ENDS_AT = {
    '1w': (now) => now.setUTCDate(now.getUTCDate() + 7),
    '2w': (now) => now.setUTCDate(now.getUTCDate() + 14),
    '1m': (now) => now.setUTCMonth(now.getUTCMonth() + 1),
    '3m': (now) => now.setUTCMonth(now.getUTCMonth() + 3),
};

/**
 * Says on the ban page when the ban will end, before it is sent: "The ban ends
 * Wed, 6 Jan 2027, 19:08 UTC+1." in the viewer's zone. Without a length, or
 * without a day the website takes, it says nothing.
 *
 * @property {HTMLFieldSetElement} element
 */
export default class extends Controller {
    static targets = ['ends', 'end', 'noEnd', 'status'];

    connect() {
        this.show = this.show.bind(this);
        // A hidden tab runs its timers late; it is right again when looked at.
        document.addEventListener('visibilitychange', this.show);
        this.show();
        this.say();
    }

    disconnect() {
        document.removeEventListener('visibilitychange', this.show);
        clearTimeout(this.tick);
        clearTimeout(this.pause);
    }

    choose() {
        this.show();
        clearTimeout(this.pause);
        this.pause = setTimeout(() => this.say(), PAUSE_MS);
    }

    // The lengths count from the sending, so the end moves on with the clock.
    show() {
        clearTimeout(this.tick);
        this.tick = setTimeout(this.show, 60_000 - (Date.now() % 60_000));

        const length = this.element.querySelector('input[type="radio"]:checked')?.value;
        const end = this.endOf(length);
        this.endsTarget.hidden = end === null;
        this.noEndTarget.hidden = length !== 'none';
        // In its two parts, as every date with a clock; say() reads it as one text.
        this.endTarget.replaceChildren(...(end === null ? [] : writtenParts(localParts(end, 'full', viewerTimeZone()))));
    }

    // Not with every minute: that would interrupt whoever is still writing.
    say() {
        const shown = [this.endsTarget, this.noEndTarget].find((line) => !line.hidden);
        this.statusTarget.textContent = shown?.textContent ?? '';
    }

    endOf(length) {
        if (length === 'date') {
            const day = this.element.querySelector('input[type="date"]');

            // A half-typed year ("0002") is before the first day the field takes.
            return day.value !== '' && day.validity.valid ? new Date(day.valueAsNumber + 86_400_000) : null;
        }

        return length in ENDS_AT ? new Date(ENDS_AT[length](new Date())) : null;
    }
}

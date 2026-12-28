import { Controller } from '@hotwired/stimulus';
import { formatLocal, localParts, viewerTimeZone, writtenParts, zoneLabel } from '../lib/local_time.js';

// Not lazy on purpose: dates are on almost every page, and a lazy controller would
// load later, so the UTC text would show for longer before it turns into local time.

const supportsPopover = typeof HTMLElement !== 'undefined' && Object.hasOwn(HTMLElement.prototype, 'popover');
const SHOW_DELAY_MS = 150;
// Time to move the pointer from the date onto the tooltip without it closing.
const HIDE_DELAY_MS = 250;
const GAP_PX = 6;
const EDGE_PX = 8;

let nextId = 0;

/**
 * Shows a server-rendered UTC <time> (twig: time_tag) in the viewer's time zone and
 * keeps the UTC time one hover or tap away. Players arrange matches in UTC, so both
 * must always be at hand – and must never disagree.
 *
 * Markup after connect, for a viewer in Berlin:
 *
 *   <time class="when" datetime="2026-09-26T23:30:00+00:00" …>
 *     <button type="button" class="when__trigger" popovertarget="when-tip-1">
 *       <span class="when__part when__part--date">Sun, 27 Sep 2026,</span>
 *       <span class="when__part when__part--clock">01:30 UTC+2</span
 *       ><span class="when__utc"> (Sat, 26 Sep 2026, 23:30 UTC)</span>
 *     </button>
 *     <span id="when-tip-1" class="when__tip" popover aria-hidden="true">Sat, 26 Sep 2026, 23:30 UTC</span>
 *   </time>
 *
 * The UTC time is also part of the button text (visually hidden), so screen readers
 * get it without opening the tooltip. Inside a link (a button there is invalid
 * HTML) the date gets a title instead; the page the link leads to has the tooltip.
 *
 * @property {HTMLTimeElement} element
 */
export default class extends Controller {
    static values = { style: String };

    connect() {
        // Built from the datetime attribute every time: Turbo restores cached pages
        // with this controller's changes already applied.
        const date = new Date(this.element.getAttribute('datetime'));
        if (Number.isNaN(date.getTime())) {
            return;
        }

        const zone = viewerTimeZone();
        const parts = localParts(date, this.styleValue, zone);
        if (parts === null) {
            return;
        }
        // The zone this date is shown in; also tells tests the conversion is done.
        this.element.dataset.whenZone = zone;

        if (zoneLabel(zone, date) === 'UTC') {
            // Same clock as UTC at that moment (a UTC viewer, or London in winter):
            // nothing to explain, only drop the year if it is this year.
            this.element.replaceChildren(...writtenParts(parts));
            return;
        }
        if (this.styleValue === 'age') {
            // The date beside it has the UTC time at hand.
            this.element.replaceChildren(...writtenParts(parts));
            return;
        }

        const utc = formatLocal(date, 'full', 'UTC');
        if (!supportsPopover || this.element.closest('a, button')) {
            this.element.replaceChildren(...writtenParts(parts), this.hiddenUtc(utc));
            this.element.title = utc;
            return;
        }

        this.buildTooltip(parts, utc);
    }

    disconnect() {
        clearTimeout(this.showTimer);
        clearTimeout(this.hideTimer);
        window.removeEventListener('scroll', this.onScroll, true);
    }

    /**
     * The button with the punctuation that follows the date ("12 Apr, fun
     * match"): Chrome may break the line after a button, so a comma would start
     * the next line. The mark moves into the date, kept in a data attribute for
     * when Turbo restores the page and this runs again.
     */
    glued(trigger) {
        const next = this.element.nextSibling;
        const found = next?.nodeType === Node.TEXT_NODE ? next.textContent.match(/^[,.;:!?)]+/) : null;
        if (found) {
            next.textContent = next.textContent.slice(found[0].length);
            this.element.dataset.whenMark = (this.element.dataset.whenMark ?? '') + found[0];
        }
        const mark = this.element.dataset.whenMark;
        if (!mark) {
            return trigger;
        }

        const glue = document.createElement('span');
        glue.className = 'when__glue';
        glue.append(trigger, mark);

        return glue;
    }

    hiddenUtc(utc) {
        const span = document.createElement('span');
        span.className = 'when__utc';
        span.textContent = ` (${utc})`;

        return span;
    }

    buildTooltip(parts, utc) {
        const id = `when-tip-${++nextId}`;

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'when__trigger';
        // Tap, click, Enter, and Space toggle the tooltip natively; Escape or a tap
        // elsewhere closes it, and only one is open at a time.
        trigger.setAttribute('popovertarget', id);
        trigger.append(...writtenParts(parts), this.hiddenUtc(utc));

        const tip = document.createElement('span');
        tip.id = id;
        tip.className = 'when__tip';
        tip.popover = 'auto';
        // The button text already carries the UTC time for assistive technology.
        tip.setAttribute('aria-hidden', 'true');
        tip.textContent = utc;

        this.element.removeAttribute('title');
        this.element.replaceChildren(this.glued(trigger), tip);
        this.trigger = trigger;
        this.tip = tip;
        this.openedByHover = false;

        this.onScroll = () => this.tip.hidePopover();
        tip.addEventListener('toggle', (event) => {
            if (event.newState === 'open') {
                this.position();
                // It is placed once; scrolling would leave it behind, so it closes.
                window.addEventListener('scroll', this.onScroll, { capture: true, passive: true });
            } else {
                this.openedByHover = false;
                window.removeEventListener('scroll', this.onScroll, true);
            }
        });

        // A click after hovering keeps the tooltip open instead of toggling it shut.
        trigger.addEventListener('click', (event) => {
            if (this.openedByHover && this.isOpen()) {
                event.preventDefault();
                this.openedByHover = false;
            }
        });

        if (window.matchMedia('(hover: hover)').matches) {
            trigger.addEventListener('mouseenter', () => this.scheduleShow());
            trigger.addEventListener('mouseleave', () => this.scheduleHide());
            tip.addEventListener('mouseenter', () => clearTimeout(this.hideTimer));
            tip.addEventListener('mouseleave', () => this.scheduleHide());
        }
    }

    isOpen() {
        return this.tip.matches(':popover-open');
    }

    scheduleShow() {
        clearTimeout(this.hideTimer);
        clearTimeout(this.showTimer);
        this.showTimer = setTimeout(() => {
            if (!this.isOpen()) {
                this.tip.showPopover();
                this.openedByHover = true;
            }
        }, SHOW_DELAY_MS);
    }

    scheduleHide() {
        clearTimeout(this.showTimer);
        // A tooltip opened by click or tap stays until Escape or a tap elsewhere.
        if (!this.openedByHover) {
            return;
        }
        clearTimeout(this.hideTimer);
        this.hideTimer = setTimeout(() => this.tip.hidePopover(), HIDE_DELAY_MS);
    }

    // Below the date, or above it when there is no room; always inside the window.
    // Script-set styles are allowed by the CSP (only style attributes in HTML are not).
    position() {
        const anchor = this.trigger.getBoundingClientRect();
        const width = this.tip.offsetWidth;
        const height = this.tip.offsetHeight;

        let top = anchor.bottom + GAP_PX;
        if (top + height > window.innerHeight - EDGE_PX && anchor.top - GAP_PX - height >= EDGE_PX) {
            top = anchor.top - GAP_PX - height;
        }
        const centered = Math.round(anchor.left + anchor.width / 2 - width / 2);

        this.tip.style.top = `${Math.round(top)}px`;
        // Only CSS knows a phone's cut-out.
        this.tip.style.left = `clamp(${EDGE_PX}px + env(safe-area-inset-left, 0px), ${centered}px, 100% - ${width + EDGE_PX}px - env(safe-area-inset-right, 0px))`;
    }
}

import { Controller } from '@hotwired/stimulus';

/*
 * A table wider than its wrapper (.table-wrapper) becomes a keyboard tab stop
 * named after the table's caption while it is wide, so the arrow keys can
 * scroll it, also where its rows have no links (WCAG 2.1.1). A table that
 * fits gets none of this, so it is no empty tab stop.
 *
 * Why our own markup, as of October 2026: the HTML Standard counts scroll
 * boxes as focusable areas, but leaves it to each browser whether Tab
 * reaches them, and says nothing about their name
 * (https://html.spec.whatwg.org/multipage/interaction.html, "Focus").
 * Firefox, and Chrome from version 130, make scroll boxes without
 * focusable content focusable (https://developer.chrome.com/blog/keyboard-focusable-scrollers);
 * Safari does not (https://bugs.webkit.org/show_bug.cgi?id=277290, open
 * since 2024). No browser gives the box a name. When Safari catches up, the
 * tab stop could go; the name would still be needed.
 *
 * While wide it also marks the sides where more of the table is hidden
 * (has-more-start, has-more-end), for the edge shadows in
 * components/_tables.scss.
 *
 * The controller owns three attributes of the wrapper, tabindex, role, and
 * aria-labelledby, and sets or removes them from a measurement alone, so a
 * page Turbo restores from its cache is put right on connect. While the
 * wrapper has the focus they stay, and it measures again when focus leaves:
 * removing tabindex from a focused box would drop the focus to the page.
 */

// Caption ids made here stay unique across lazy frames that load again.
let captionCount = 0;

export default class extends Controller {
    connect() {
        this.measure = this.measure.bind(this);
        this.observer = new ResizeObserver(this.measure);
        // The wrapper changes with the window; the table with fonts, a
        // <details> that opens, or a column that appears.
        this.observer.observe(this.element);
        const table = this.element.querySelector('table');
        if (table) {
            this.observer.observe(table);
        }
        this.element.addEventListener('focusout', this.measure);
        this.markEdges = this.markEdges.bind(this);
        this.element.addEventListener('scroll', this.markEdges, { passive: true });
        this.measure();
    }

    disconnect() {
        this.observer.disconnect();
        this.element.removeEventListener('focusout', this.measure);
        this.element.removeEventListener('scroll', this.markEdges);
        this.apply(false);
    }

    measure() {
        if (this.element !== document.activeElement) {
            this.apply(this.isWide());
        }
        this.markEdges();
    }

    // Which sides hide more of the table; a pixel of rounding does not count.
    markEdges() {
        const wide = this.element.classList.contains('is-wide');
        const rest = this.element.scrollWidth - this.element.clientWidth;
        const scrolled = Math.abs(this.element.scrollLeft);
        this.element.classList.toggle('has-more-start', wide && scrolled > 1);
        this.element.classList.toggle('has-more-end', wide && scrolled < rest - 1);
    }

    // Wide only by more than a pixel: Firefox reports a pixel of rounding as
    // overflow (tests/e2e/table_wrapper.spec.ts). A stacked responsive table
    // (overflow: visible) does not scroll at all.
    isWide() {
        const style = window.getComputedStyle(this.element);

        return style.overflowX !== 'visible' && this.element.scrollWidth - this.element.clientWidth > 1;
    }

    apply(wide) {
        const caption = this.element.querySelector('caption');
        this.element.classList.toggle('is-wide', wide);
        if (!wide) {
            this.element.removeAttribute('tabindex');
            this.element.removeAttribute('role');
            this.element.removeAttribute('aria-labelledby');

            return;
        }
        this.element.setAttribute('tabindex', '0');
        if (caption) {
            if (!caption.id) {
                captionCount += 1;
                caption.id = `table-caption-${captionCount}`;
            }
            this.element.setAttribute('role', 'region');
            this.element.setAttribute('aria-labelledby', caption.id);
        }
    }
}

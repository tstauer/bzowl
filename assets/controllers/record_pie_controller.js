import { Controller } from '@hotwired/stimulus';

/*
 * The record pie on the team page and in "Your team"
 * (templates/components/team_record.html.twig). An extra on a pie that is
 * complete without it; it only adds and removes classes, and the styles
 * live in components/_record-pie.scss.
 *
 * Link: pointing at a slice or a number marks both (.is-linked, and
 * .is-linking on the record). A click or tap keeps the mark; a second tap,
 * a tap outside, or Escape clears it.
 *
 * Draw-in: once, when the card first scrolls into view (.is-drawing). Not
 * for a card already in view when the page loads, so a visible pie never
 * flashes empty, and never with reduced motion. The class goes on the first
 * animationend, on disconnect, and before Turbo caches the page, so a
 * cached page never shows an empty pie.
 */
export default class extends Controller {
    static targets = ['slice', 'item'];

    connect() {
        this.kept = null;
        this.clearOutside = (event) => {
            if (this.kept && !this.element.contains(event.target)) {
                this.keep(null);
            }
        };
        this.clearOnEscape = (event) => {
            if (event.key === 'Escape' && this.kept) {
                this.keep(null);
            }
        };
        this.stopDrawingBeforeCache = () => this.stopDrawing();
        document.addEventListener('click', this.clearOutside);
        document.addEventListener('keydown', this.clearOnEscape);
        document.addEventListener('turbo:before-cache', this.stopDrawingBeforeCache);
        this.drawInWhenSeen();
    }

    disconnect() {
        document.removeEventListener('click', this.clearOutside);
        document.removeEventListener('keydown', this.clearOnEscape);
        document.removeEventListener('turbo:before-cache', this.stopDrawingBeforeCache);
        this.observer?.disconnect();
        this.stopDrawing();
        this.show(null);
    }

    link(event) {
        this.show(event.currentTarget.dataset.outcome);
    }

    unlink() {
        this.show(this.kept);
    }

    toggle(event) {
        const outcome = event.currentTarget.dataset.outcome;
        this.keep(this.kept === outcome ? null : outcome);
    }

    keep(outcome) {
        this.kept = outcome;
        this.show(outcome);
    }

    show(outcome) {
        this.element.classList.toggle('is-linking', Boolean(outcome));
        [...this.sliceTargets, ...this.itemTargets].forEach((element) => {
            element.classList.toggle('is-linked', element.dataset.outcome === outcome);
        });
    }

    drawInWhenSeen() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) {
            return;
        }

        // The observer's first report comes after the page is laid out and
        // Turbo has scrolled it, so it tells whether the card was in view on
        // load; measuring in connect() would use the previous page's scroll.
        let first = true;
        this.observer = new IntersectionObserver((entries) => {
            const seen = entries.some((entry) => entry.isIntersecting);
            const onLoad = first;
            first = false;
            if (!seen) {
                return;
            }
            this.observer.disconnect();
            this.observer = null;
            if (onLoad) {
                return;
            }
            this.element.classList.add('is-drawing');
            this.element.addEventListener('animationend', () => this.stopDrawing(), { once: true });
            // If no animation runs at all, the separators must not stay hidden.
            this.drawingTimeout = window.setTimeout(() => this.stopDrawing(), 1500);
        }, { threshold: 0.5 });
        this.observer.observe(this.element);
    }

    stopDrawing() {
        window.clearTimeout(this.drawingTimeout);
        this.element.classList.remove('is-drawing');
    }
}

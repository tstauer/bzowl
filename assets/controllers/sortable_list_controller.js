import { Controller } from '@hotwired/stimulus';

/*
 * A list with sort headings that reloads in a Turbo frame (the team page's
 * match list, templates/components/sort_headings.html.twig). Turbo follows the
 * heading links; this controller makes a tap show at once and keeps the order
 * the player meant (Daylight: "Match list: while it sorts").
 *
 * - At the tap, the tapped heading takes aria-sort and the arrow, the line
 *   above the list names the new order, and a spinner sits beside the arrow
 *   (none with reduced motion, components/_spinner.scss). The rows stay until
 *   Turbo swaps in the sorted list.
 * - Two taps on the same heading within half a second count as one, so a
 *   habitual double click does not turn the order back. A slower second tap
 *   is meant and turns it round. Turbo cancels the earlier request, so a late
 *   answer to it never replaces the newer list.
 * - The server renders each link for the order of the rows. While a sorted
 *   list is on its way, the headings already show the new order, so the
 *   tapped link is pointed at the order after the one shown (the map's
 *   "next") right before Turbo reads it.
 * - Turbo cannot stop a list it is already putting in. If an earlier list
 *   arrives while the one for the last tap is on its way, it is not put in:
 *   the rows, the headings, and the focus stay until the last tap's list.
 *   A page link tapped meanwhile takes over: its list is the one that comes.
 * - Once the list is in, focus goes back to the tapped heading (the frame
 *   replaced it), and the status line outside the frame names the order.
 *   Emptied first, so the same words are announced again. After a page link
 *   the focus goes to the list's caption, and the status line says the line
 *   beside the links ("Matches 11 to 20 of 110").
 * - Without a connection or on a server error, the headings and the line go
 *   back to the order the rows are in, and the page stays. So does a page
 *   restored from Turbo's cache, which may have been saved right after a tap.
 *
 * The map (orders value) comes from the server, one entry per order: its
 * url, the column and aria-sort of its heading, the line (its start in bold
 * is the lead), the announcement, and the order a tap on each column asks for
 * next. So the toggle rule and the words stay in PHP and the translations.
 */
const DOUBLE_TAP_MS = 500;

export default class extends Controller {
    static targets = ['list', 'lead', 'line', 'heading', 'arrow', 'status'];
    static values = { orders: Object };
    static classes = ['spinner'];

    connect() {
        this.lastTap = null;
        this.pending = null;
        this.shown = this.rendered;
        this.settle();
    }

    disconnect() {
        cancelAnimationFrame(this.announcing);
    }

    sort(event) {
        const heading = this.headingTargets.find((target) => target.contains(event.currentTarget));
        const state = this.ordersValue[this.shown];
        if (!heading || !state) {
            return;
        }
        const column = heading.dataset.column;
        const order = state.next[column];
        event.currentTarget.setAttribute('href', this.ordersValue[order].url);

        // A new tab or window: the browser follows the link as it now is.
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const tap = this.lastTap;
        if (tap && tap.column === column && event.timeStamp - tap.time < DOUBLE_TAP_MS) {
            event.preventDefault();
            return;
        }
        this.lastTap = { column, time: event.timeStamp };
        this.pending = { order, column };
        this.show(order, true);
        this.clearStatus();
        // Turbo follows the link now and loads the frame.
    }

    // turbo:before-fetch-request: another link than the tapped heading
    // (a page link) reloads the frame, so the tapped order will not come.
    requested(event) {
        if (event.target !== event.currentTarget || !this.pending) {
            return;
        }
        const url = new URL(this.ordersValue[this.pending.order].url, document.baseURI);
        if (String(event.detail.url) !== url.href) {
            this.pending = null;
        }
    }

    // turbo:before-frame-render: decided when Turbo puts the list in, which
    // may be later than this event (a paused render).
    rendering(event) {
        if (event.target !== event.currentTarget) {
            return;
        }
        const render = event.detail.render;
        event.detail.render = (current, next) => {
            const order = next.querySelector('[data-sortable-list-target~="list"]')?.dataset.order;
            if (this.pending && order && order !== this.pending.order) {
                return;
            }
            render(current, next);
        };
    }

    // turbo:frame-missing: an answer without the list (a server error page).
    // Turbo would show "Content missing" in the frame; keep the rows instead.
    missing(event) {
        if (event.target !== event.currentTarget) {
            return;
        }
        event.preventDefault();
        this.failed(event);
    }

    loaded(event) {
        if (event.target !== event.currentTarget) {
            return;
        }
        const pending = this.pending;
        // An earlier list, while the one for the last tap is on its way.
        if (pending && pending.order !== this.rendered) {
            this.show(pending.order, true);
            return;
        }
        this.pending = null;
        this.shown = this.rendered;
        const active = document.activeElement;
        if (!active || active === document.body || this.element.contains(active)) {
            if (pending) {
                this.headingTargets.find((heading) => heading.dataset.column === pending.column)
                    ?.querySelector('a')
                    ?.focus({ preventScroll: true });
            } else {
                // Scrolls there: the links stand at the end of the list.
                this.element.querySelector('caption')?.focus();
            }
        }
        this.announce(pending
            ? this.ordersValue[this.shown].status
            : this.element.querySelector('.pagination__status')?.textContent ?? '');
    }

    failed(event) {
        if (event.target !== event.currentTarget) {
            return;
        }
        this.pending = null;
        this.shown = this.rendered;
        this.settle();
    }

    // The order the rows are in, as the server rendered them.
    get rendered() {
        return this.hasListTarget ? this.listTarget.dataset.order : null;
    }

    // Shows the order of the rows again, with links to the next orders.
    settle() {
        const state = this.ordersValue[this.shown];
        if (!state) {
            return;
        }
        this.show(this.shown, false);
        this.headingTargets.forEach((heading) => {
            heading.querySelector('a')?.setAttribute('href', this.ordersValue[state.next[heading.dataset.column]].url);
        });
        this.clearStatus();
    }

    clearStatus() {
        cancelAnimationFrame(this.announcing);
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = '';
        }
    }

    show(order, busy) {
        const state = this.ordersValue[order];
        this.shown = order;
        this.element.querySelectorAll('[data-sortable-list-spinner]').forEach((spinner) => spinner.remove());
        this.headingTargets.forEach((heading) => {
            if (heading.dataset.column !== state.column) {
                heading.removeAttribute('aria-sort');
                return;
            }
            heading.setAttribute('aria-sort', state.ariaSort);
            const link = heading.querySelector('a');
            if (this.hasArrowTarget && link) {
                link.append(this.arrowTarget);
            }
            if (busy && link) {
                link.append(this.spinner());
            }
        });
        if (this.hasLeadTarget) {
            this.leadTarget.textContent = state.lead;
        }
        if (this.hasLineTarget) {
            this.lineTarget.textContent = state.line;
        }
    }

    spinner() {
        const spinner = document.createElement('span');
        spinner.classList.add(...this.spinnerClasses);
        spinner.setAttribute('aria-hidden', 'true');
        spinner.dataset.sortableListSpinner = '';
        return spinner;
    }

    announce(text) {
        if (!this.hasStatusTarget) {
            return;
        }
        this.clearStatus();
        this.announcing = requestAnimationFrame(() => {
            this.statusTarget.textContent = text;
        });
    }
}

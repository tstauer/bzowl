import { Controller } from '@hotwired/stimulus';

// The header's disclosures: the burger toggle opens the navigation list, the
// avatar opens the account menu. Only one stays open at a time. Escape closes
// either and returns focus to its trigger; a click outside the account menu, or
// focus leaving it, closes it too (docs/design/daylight.md, "Header").
export default class extends Controller {
    static targets = ['menu', 'toggle', 'accountButton', 'accountMenu'];

    connect() {
        this.onDocumentClick = (event) => {
            if (this.accountOpen && !this.accountMenuTarget.contains(event.target)
                && !this.accountButtonTarget.contains(event.target)) {
                this.setAccountOpen(false);
            }
        };
        this.onKeydown = (event) => {
            if (event.key !== 'Escape') {
                return;
            }
            if (this.accountOpen) {
                this.setAccountOpen(false);
                this.accountButtonTarget.focus();
            }
            if (this.menuOpen) {
                this.setMenuOpen(false);
                this.toggleTarget.focus();
            }
        };
        // Back shows the cached page: it must not come back with a disclosure open.
        this.onBeforeCache = () => {
            this.setAccountOpen(false);
            this.setMenuOpen(false);
        };
        document.addEventListener('click', this.onDocumentClick);
        document.addEventListener('keydown', this.onKeydown);
        document.addEventListener('turbo:before-cache', this.onBeforeCache);
    }

    disconnect() {
        document.removeEventListener('click', this.onDocumentClick);
        document.removeEventListener('keydown', this.onKeydown);
        document.removeEventListener('turbo:before-cache', this.onBeforeCache);
    }

    toggle() {
        const open = !this.menuOpen;
        if (open) {
            this.setAccountOpen(false);
        }
        this.setMenuOpen(open);
    }

    toggleAccount() {
        const open = !this.accountOpen;
        if (open) {
            this.setMenuOpen(false);
        }
        this.setAccountOpen(open);
    }

    get menuOpen() {
        return this.menuTarget.classList.contains('is-open');
    }

    setMenuOpen(open) {
        this.menuTarget.classList.toggle('is-open', open);
        this.toggleTarget.setAttribute('aria-expanded', String(open));
    }

    // Tabbing past the last entry leaves nothing open over the page.
    accountFocusOut(event) {
        const next = event.relatedTarget;
        if (next && this.accountOpen && !this.accountMenuTarget.contains(next)
            && !this.accountButtonTarget.contains(next)) {
            this.setAccountOpen(false);
        }
    }

    get accountOpen() {
        return this.hasAccountButtonTarget && this.accountButtonTarget.getAttribute('aria-expanded') === 'true';
    }

    setAccountOpen(open) {
        if (!this.hasAccountButtonTarget) {
            return;
        }
        this.accountButtonTarget.setAttribute('aria-expanded', String(open));
        this.accountMenuTarget.hidden = !open;
    }
}

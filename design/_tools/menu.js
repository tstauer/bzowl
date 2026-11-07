// Disclosures for the main navigation (mirrors assets/controllers/nav_controller.js):
// the burger toggle opens the list, the "More" button opens the overflow panel,
// the avatar opens the account menu. Each trigger owns aria-expanded; only one
// stays open at a time. Escape closes and returns focus; a click outside, or
// focus leaving, closes the More panel and the account menu. Systems that
// never collapse hide the toggle.
document.addEventListener('DOMContentLoaded', () => {
    const disclosures = [];
    const wire = (trigger, target, onToggle, { light = false } = {}) => {
        if (!trigger || !target) {
            return;
        }
        const setOpen = (open) => {
            trigger.setAttribute('aria-expanded', String(open));
            onToggle(open);
        };
        trigger.addEventListener('click', (event) => {
            event.stopPropagation();
            const open = trigger.getAttribute('aria-expanded') !== 'true';
            if (open) {
                for (const other of disclosures) {
                    if (other.trigger !== trigger && other.trigger.getAttribute('aria-expanded') === 'true') {
                        other.setOpen(false);
                    }
                }
            }
            setOpen(open);
        });
        if (light) {
            // Tabbing past the last entry leaves nothing open over the page.
            for (const el of [trigger, target]) {
                el.addEventListener('focusout', (event) => {
                    const next = event.relatedTarget;
                    if (next && !trigger.contains(next) && !target.contains(next) && trigger.getAttribute('aria-expanded') === 'true') {
                        setOpen(false);
                    }
                });
            }
        }
        disclosures.push({ trigger, target, setOpen, light });
    };

    const list = document.getElementById('site-nav-list');
    wire(document.querySelector('.site-nav__toggle'), list, (open) => {
        list.classList.toggle('is-open', open);
        document.documentElement.classList.toggle('nav-open', open);
    });
    const panel = document.getElementById('more-panel');
    wire(document.querySelector('.site-nav__more'), panel, (open) => {
        panel.hidden = !open;
        document.documentElement.classList.toggle('more-open', open);
    }, { light: true });
    const account = document.getElementById('account-menu');
    wire(document.querySelector('.account__user'), account, (open) => {
        account.hidden = !open;
    }, { light: true });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }
        for (const { trigger, setOpen } of disclosures) {
            if (trigger.getAttribute('aria-expanded') === 'true') {
                setOpen(false);
                trigger.focus();
            }
        }
    });
    document.addEventListener('click', (event) => {
        for (const { trigger, target, setOpen, light } of disclosures) {
            if (light && trigger.getAttribute('aria-expanded') === 'true' && !target.contains(event.target)) {
                setOpen(false);
            }
        }
    });
});

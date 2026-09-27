// Disclosures for the main navigation (mirrors assets/controllers/nav_controller.js):
// the burger toggle opens the list, the "More" button opens the overflow panel.
// Each trigger owns aria-expanded; Escape closes and returns focus, a click
// outside closes the More panel. Systems that never collapse hide the toggle.
document.addEventListener('DOMContentLoaded', () => {
    const disclosures = [];
    const wire = (trigger, target, onToggle) => {
        if (!trigger || !target) {
            return;
        }
        const setOpen = (open) => {
            trigger.setAttribute('aria-expanded', String(open));
            onToggle(open);
        };
        trigger.addEventListener('click', (event) => {
            event.stopPropagation();
            setOpen(trigger.getAttribute('aria-expanded') !== 'true');
        });
        disclosures.push({ trigger, target, setOpen });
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
    });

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
        for (const { trigger, target, setOpen } of disclosures) {
            if (target.id === 'more-panel' && trigger.getAttribute('aria-expanded') === 'true' && !target.contains(event.target)) {
                setOpen(false);
            }
        }
    });
});

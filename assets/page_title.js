/*
 * A browser reads the title of each page it loads. Turbo only swaps the body,
 * so after a link a screen reader heard nothing. The line [data-page-title]
 * (templates/base.html.twig) says the title then (docs/design/daylight.md,
 * "Page changes").
 */

// Long enough for the screen reader to know the new page's empty line: it
// hears a change, not a line that arrives with its text.
const PAUSE = 200;

let shown = document.body;
let timer;

document.addEventListener('turbo:render', () => {
    // A list that loads in its frame also fires this; it has its own line.
    if (document.body === shown) {
        return;
    }
    shown = document.body;
    clearTimeout(timer);
    // A copy from Turbo's memory: the page itself follows.
    if (document.documentElement.hasAttribute('data-turbo-preview')) {
        return;
    }
    const line = document.querySelector('[data-page-title]');
    // A page that puts the focus on its error or its results is heard there.
    if (!line || document.querySelector('[autofocus]')) {
        return;
    }
    // A copy may still hold the text of the last time.
    line.textContent = '';
    timer = setTimeout(() => {
        line.textContent = document.title;
    }, PAUSE);
});

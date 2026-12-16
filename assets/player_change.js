import { cache } from '@hotwired/turbo';
import { forget } from './lib/unread_count.js';

/*
 * When the signed-in player changes, this browser tab must show nothing more of
 * the one before: they logged out, their login ended, or somebody else logged
 * in, maybe in another tab. The account in the header says who is signed in
 * (data-viewer-id).
 *
 * Turbo keeps the last pages in memory, with the player's name, team, and
 * messages. It shows them on Back, and for a moment when a link leads to one of
 * them.
 */
const signedIn = () => document.querySelector('[data-viewer-id]')?.dataset.viewerId ?? null;

// Undefined until the first page is there.
let player;

function pageShown() {
    const before = player;
    player = signedIn();
    if (player === null) {
        forget();
    }
    if (before !== undefined && before !== player) {
        // Not at once: the page just left is the player's too, and Turbo puts
        // it into its memory only after this event, in a timer of 0 ms that it
        // started before. Equal timers run in the order they were started:
        // https://html.spec.whatwg.org/multipage/timers-and-user-prompts.html#run-steps-after-a-timeout
        setTimeout(() => cache.clear(), 0);
    }
}

// Error pages are rendered without a "turbo:load".
document.addEventListener('turbo:load', pageShown);
document.addEventListener('turbo:render', pageShown);

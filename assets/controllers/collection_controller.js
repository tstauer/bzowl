import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/**
 * Adds and removes the items of a form collection, such as the teams of a
 * match (design/daylight "Matches: more than two teams in the form").
 *
 * Its buttons come hidden, so a page without the script shows none that do
 * nothing. "Add" hides at the maximum, where the limit line shows; without a
 * maximum there is no limit. "Remove" shows only above the minimum. Every
 * [data-collection-number] in an item says the item's place, so legends and
 * button names follow when an item goes.
 *
 * The countText target, the text of the "Official match" card, says what a
 * match of these sides counts toward: by their number and by how many have no
 * league team (docs/design/daylight.md "Match form"). The rule is the one of
 * MatchEditType::officialCounts(), the texts come from the server.
 *
 * @property {string} prototypeValue
 * @property {number} indexValue
 * @property {number} minValue
 * @property {number} maxValue
 * @property {boolean} hasMaxValue
 * @property {{ratings: string, season: string, players: string, nothing: string, needs_team: string}} textsValue
 * @property {boolean} hasTextsValue
 * @property {HTMLElement} listTarget
 * @property {HTMLButtonElement} addTarget
 * @property {boolean} hasAddTarget
 * @property {HTMLElement} limitTarget
 * @property {boolean} hasLimitTarget
 * @property {HTMLButtonElement[]} removeTargets
 * @property {HTMLSelectElement[]} teamTargets
 * @property {HTMLElement} countTextTarget
 * @property {boolean} hasCountTextTarget
 */
export default class extends Controller {
    static targets = ['list', 'add', 'limit', 'remove', 'team', 'countText'];
    static values = {
        index: Number,
        prototype: String,
        min: Number,
        max: Number,
        texts: Object,
    };

    connect() {
        // The next key follows the largest one on the page, never the count:
        // a form sent back after a removal has gaps (0, 2), and a page Turbo
        // restores keeps the items added before.
        const keys = this.items.map((item) => Number(item.dataset.collectionIndex)).filter(Number.isInteger);
        this.indexValue = Math.max(-1, ...keys) + 1;
        this.update();
    }

    get items() {
        return [...this.listTarget.children];
    }

    get full() {
        return this.hasMaxValue && this.items.length >= this.maxValue;
    }

    addItem() {
        if (this.full) {
            return;
        }

        this.listTarget.insertAdjacentHTML('beforeend', this.prototypeValue.replace(/__name__/g, String(this.indexValue)));
        this.indexValue++;
        // Before "Add" may hide at the limit, so the focus never falls to the page.
        this.listTarget.lastElementChild?.querySelector('select, input:not([type=hidden])')?.focus();
        this.update();
    }

    removeItem(event) {
        if (this.items.length <= this.minValue) {
            return;
        }

        this.items.find((item) => item.contains(event.target))?.remove();
        this.update();
        // The button went with its item; "Add" is the nearest way on.
        if (this.hasAddTarget && !this.addTarget.hidden) {
            this.addTarget.focus();
        }
    }

    update() {
        const count = this.items.length;

        if (this.hasAddTarget) {
            this.addTarget.hidden = this.full;
        }
        if (this.hasLimitTarget) {
            this.limitTarget.hidden = !this.full;
        }
        this.removeTargets.forEach((button) => {
            button.hidden = count <= this.minValue;
        });
        this.items.forEach((item, index) => {
            item.querySelectorAll('[data-collection-number]').forEach((number) => {
                number.textContent = String(index + 1);
            });
        });
        if (this.hasCountTextTarget && this.hasTextsValue) {
            const text = this.textsValue[this.officialCounts];
            // The text is a status: written again unchanged, it would be read out again.
            if (this.countTextTarget.textContent !== text) {
                this.countTextTarget.textContent = text;
            }
        }
    }

    get officialCounts() {
        const sides = this.items.length;
        const withoutTeam = this.teamTargets.filter((team) => team.value === 'none').length;
        if (withoutTeam === 0) {
            return sides > this.minValue ? 'season' : 'ratings';
        }
        if (withoutTeam === sides) {
            return 'needs_team';
        }

        return sides > this.minValue ? 'nothing' : 'players';
    }
}

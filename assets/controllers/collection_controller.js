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
 * button names follow when an item goes. The countText target says what this
 * many items mean: fewText up to the minimum, manyText above it.
 *
 * @property {string} prototypeValue
 * @property {number} indexValue
 * @property {number} minValue
 * @property {number} maxValue
 * @property {boolean} hasMaxValue
 * @property {string} fewTextValue
 * @property {string} manyTextValue
 * @property {HTMLElement} listTarget
 * @property {HTMLButtonElement} addTarget
 * @property {boolean} hasAddTarget
 * @property {HTMLElement} limitTarget
 * @property {boolean} hasLimitTarget
 * @property {HTMLButtonElement[]} removeTargets
 * @property {HTMLElement} countTextTarget
 * @property {boolean} hasCountTextTarget
 */
export default class extends Controller {
    static targets = ['list', 'add', 'limit', 'remove', 'countText'];
    static values = {
        index: Number,
        prototype: String,
        min: Number,
        max: Number,
        fewText: String,
        manyText: String,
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
        if (this.hasCountTextTarget && this.fewTextValue !== '') {
            this.countTextTarget.textContent = count > this.minValue ? this.manyTextValue : this.fewTextValue;
        }
    }
}

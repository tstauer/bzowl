import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/**
 * @property {string} prototypeValue
 * @property {boolean} hasMaxValue
 * @property {boolean} hasMinValue
 * @property {integer} maxValue
 * @property {integer} minValue
 * @property {HTMLElement} listTarget
 * @property {HTMLElement} element
 */
export default class extends Controller {
    static targets = ['list', 'add'];
    static values = {
        index: Number,
        prototype: String,
        min: Number,
        max: Number
    };

    connect() {
        this.indexValue = this.listTarget.children.length;
        this.updateButtonStates();
    }

    addItem() {
        const currentCount = this.listTarget.children.length;

        if (this.hasMaxValue && currentCount >= this.maxValue) {
            return;
        }

        this.listTarget.insertAdjacentHTML('beforeend', this.prototypeValue.replace(/__name__/g, this.indexValue));
        this.indexValue++;
        this.updateButtonStates();
    }

    removeItem(event) {
        const currentCount = this.listTarget.children.length;

        if (this.hasMinValue && currentCount <= this.minValue) {
            return;
        }

        [...this.listTarget.children].find((item) => item.contains(event.target)).remove();
        this.updateButtonStates();
    }

    updateButtonStates() {
        const currentCount = this.listTarget.children.length;

        // Update the "Add" button
        const addButtons = this.element.querySelectorAll('[data-action="collection#addItem"]');
        addButtons.forEach(button => {
            if (this.hasMaxValue && currentCount >= this.maxValue) {
                button.disabled = true;
                button.setAttribute('aria-disabled', 'true');
            } else {
                button.disabled = false;
                button.removeAttribute('aria-disabled');
            }
        });

        // Update "Remove Team" buttons
        const removeButtons = this.listTarget.querySelectorAll('[data-action="collection#removeItem"]');
        removeButtons.forEach(button => {
            if (this.hasMinValue && currentCount <= this.minValue) {
                button.disabled = true;
                button.setAttribute('aria-disabled', 'true');
            } else {
                button.disabled = false;
                button.removeAttribute('aria-disabled');
            }
        });

        this.listTarget.querySelectorAll('[data-collection-number]').forEach((number, index) => {
            number.textContent = String(index + 1);
        });
    }
}

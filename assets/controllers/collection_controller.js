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

        const newForm = this.prototypeValue.replace(/__name__/g, this.indexValue);

        const wrapper = document.createElement('div');
        wrapper.className = 'match-result-item';

        // Get the remove button HTML from an existing item
        const existingItem = this.listTarget.querySelector('.match-result-item');
        const removeButton = existingItem ? existingItem.querySelector('[data-action="collection#removeItem"]').outerHTML : '';

        wrapper.innerHTML = newForm + removeButton;

        this.listTarget.appendChild(wrapper);
        this.indexValue++;
        this.updateButtonStates();
    }

    removeItem(event) {
        const currentCount = this.listTarget.children.length;

        if (this.hasMinValue && currentCount <= this.minValue) {
            return;
        }

        event.target.closest('.match-result-item').remove();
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

        if (this.minValue === this.maxValue) {
            addButtons.forEach(button => button.setAttribute('hidden', ''));
            removeButtons.forEach(button => button.setAttribute('hidden', ''));
        }
    }
}

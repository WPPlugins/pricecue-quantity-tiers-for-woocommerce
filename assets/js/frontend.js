(() => {
    'use strict';

    const initSelector = (selector) => {
        const form = selector.closest('form.cart');
        if (!form || form.classList.contains('pcqt-quantity-controlled')) return;

        const radios = Array.from(selector.querySelectorAll('input[data-pcqt-threshold]'));
        if (!radios.length) return;

        // Keep the native submitted quantity, including themes that already hide it.
        const quantityFields = form.querySelectorAll('[name="quantity"]');
        if (quantityFields.length > 1) return;
        let quantityInput = quantityFields[0];
        if (quantityInput && (quantityInput.tagName !== 'INPUT' || quantityInput.disabled)) return;

        const isValid = (radio) => {
            const qty = Number(radio.value);
            if (radio.disabled || !Number.isSafeInteger(qty) || qty < 1) return false;
            if (!quantityInput) return true;
            const min = quantityInput.min === '' ? 1 : Number(quantityInput.min);
            const max = quantityInput.max === '' ? Infinity : Number(quantityInput.max);
            if (qty < min || qty > max) return false;
            const step = quantityInput.step === 'any' ? 0 : Number(quantityInput.step || 1);
            const base = quantityInput.min === '' ? Number(quantityInput.getAttribute('value') || 0) : min;
            return !(step > 0) || Math.abs((qty - base) / step - Math.round((qty - base) / step)) < 1e-8;
        };

        radios.forEach((radio) => {
            if (!isValid(radio)) {
                radio.disabled = true;
                const card = radio.closest('.pcqt-tier-card');
                if (card) card.classList.add('is-disabled');
            }
        });
        const available = radios.filter((radio) => !radio.disabled);
        if (!available.length) return;

        // Some product templates omit the quantity input completely. Supply one
        // only when there is no existing field to submit.
        if (!quantityInput) {
            quantityInput = document.createElement('input');
            quantityInput.type = 'hidden';
            quantityInput.name = 'quantity';
            form.appendChild(quantityInput);
        }

        let selected = available.find((radio) => Number(radio.value) === Number(quantityInput.value)) || available[0];
        let syncing = false;

        const sync = (notify = false) => {
            if (syncing) return;
            syncing = true;
            try {
                radios.forEach((radio) => {
                    const active = radio === selected;
                    radio.checked = active;
                    const card = radio.closest('.pcqt-tier-card');
                    if (card) card.classList.toggle('is-selected', active);
                });
                const changed = quantityInput.value !== selected.value;
                quantityInput.value = selected.value;
                if (notify && changed) {
                    quantityInput.dispatchEvent(new Event('input', { bubbles: true }));
                    quantityInput.dispatchEvent(new Event('change', { bubbles: true }));
                }
                // A theme listener must not leave a different quantity selected.
                quantityInput.value = selected.value;
            } finally {
                syncing = false;
            }
        };

        radios.forEach((radio) => {
            radio.addEventListener('change', () => {
                if (!radio.checked || radio.disabled) return;
                selected = radio;
                sync(true);
            });
        });
        quantityInput.addEventListener('input', () => sync());
        quantityInput.addEventListener('change', () => sync());
        form.addEventListener('submit', () => sync(), true);

        sync(true);
        // Hide the quantity wrapper (including native +/- controls), not the field
        // itself from form submission. Do not affect unrelated forms or products.
        const wrapper = quantityInput.closest('.quantity');
        (wrapper && form.contains(wrapper) && !wrapper.contains(selector) ? wrapper : quantityInput)
            .classList.add('pcqt-quantity-hidden');
        form.classList.add('pcqt-quantity-controlled');
        selector.hidden = false;
    };

    const init = () => {
        document.querySelectorAll('[data-pcqt-selector]').forEach(initSelector);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();

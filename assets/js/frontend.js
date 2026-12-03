(() => {
    'use strict';

    const numberValue = (value, fallback = 0) => {
        const parsed = Number.parseFloat(value);
        return Number.isFinite(parsed) ? parsed : fallback;
    };


    const formatPrice = (value, helper) => {
        const decimals = Math.max(0, Number.parseInt(helper.dataset.pcqtPriceDecimals || '2', 10) || 0);
        const decimalSeparator = helper.dataset.pcqtDecimalSeparator ?? '.';
        const thousandSeparator = helper.dataset.pcqtThousandSeparator ?? ',';
        const currencySymbol = helper.dataset.pcqtCurrencySymbol ?? '';
        const priceFormat = helper.dataset.pcqtPriceFormat || '%1$s%2$s';
        const absolute = Math.abs(numberValue(value, 0));
        const fixed = absolute.toFixed(decimals);
        const parts = fixed.split('.');
        const whole = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandSeparator);
        const formattedNumber = decimals > 0
            ? `${whole}${decimalSeparator}${parts[1] || ''.padEnd(decimals, '0')}`
            : whole;
        const formatted = priceFormat
            .replace('%1$s', currencySymbol)
            .replace('%2$s', formattedNumber)
            .replace(/&nbsp;/g, '\u00a0');

        return numberValue(value, 0) < 0 ? `-${formatted}` : formatted;
    };

    const initSelector = (selector) => {
        const form = selector.closest('form.cart');
        if (!form) return;

        const quantityInput = form.querySelector('input.qty');
        if (!quantityInput) return;

        const radios = Array.from(selector.querySelectorAll('input[data-pcqt-threshold]'));
        if (!radios.length) return;

        const helper = selector.querySelector('[data-pcqt-helper]');
        const helperBaseText = helper ? helper.textContent.trim() : '';

        const enabledRadios = () => radios.filter((radio) => !radio.disabled);

        const setSelected = (selected) => {
            radios.forEach((radio) => {
                const active = radio === selected;
                radio.checked = active;

                const card = radio.closest('.pcqt-tier-card');
                if (card) {
                    card.classList.toggle('is-selected', active);
                }
            });
        };

        const updateHelper = (quantity) => {
            if (!helper) return;

            const threshold = numberValue(helper.dataset.pcqtFinalThreshold, 0);
            const unitPrice = numberValue(helper.dataset.pcqtFinalUnitPrice, 0);

            if (quantity > threshold && threshold > 0) {
                const template = helper.dataset.pcqtMoreTemplate || '{quantity} units × {unit_price} = {total}';
                const total = quantity * unitPrice;
                const values = {
                    quantity: String(quantity),
                    unit_price: formatPrice(unitPrice, helper),
                    total: formatPrice(total, helper)
                };
                helper.textContent = template.replace(/\{(quantity|unit_price|total)\}/g, (_, token) => values[token]);
                helper.classList.add('is-expanded');
                return;
            }

            helper.textContent = helperBaseText;
            helper.classList.remove('is-expanded');
        };

        const syncFromQuantity = () => {
            const quantity = numberValue(quantityInput.value, 1);
            let selected = null;
            let bestThreshold = -Infinity;

            enabledRadios().forEach((radio) => {
                const threshold = numberValue(radio.dataset.pcqtThreshold, 0);
                if (threshold <= quantity && threshold > bestThreshold) {
                    bestThreshold = threshold;
                    selected = radio;
                }
            });

            if (!selected) {
                selected = enabledRadios()[0] || null;
            }

            if (selected) {
                setSelected(selected);
            }

            updateHelper(quantity);
        };

        radios.forEach((radio) => {
            radio.addEventListener('change', () => {
                if (!radio.checked || radio.disabled) return;

                let target = numberValue(radio.dataset.pcqtThreshold, 1);
                const min = numberValue(quantityInput.min, 1);
                const max = quantityInput.max === '' ? Infinity : numberValue(quantityInput.max, Infinity);
                const step = quantityInput.step && quantityInput.step !== 'any'
                    ? numberValue(quantityInput.step, 1)
                    : 1;

                target = Math.max(min, Math.min(max, target));

                if (step > 0 && Number.isFinite(step)) {
                    const steps = Math.round((target - min) / step);
                    target = min + (steps * step);
                }

                quantityInput.value = String(target);
                quantityInput.dispatchEvent(new Event('input', { bubbles: true }));
                quantityInput.dispatchEvent(new Event('change', { bubbles: true }));
                syncFromQuantity();
            });
        });

        quantityInput.addEventListener('input', syncFromQuantity);
        quantityInput.addEventListener('change', syncFromQuantity);
        syncFromQuantity();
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

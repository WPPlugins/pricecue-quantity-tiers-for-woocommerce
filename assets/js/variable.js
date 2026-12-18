(($) => {
    'use strict';

    function initialize(selector) {
        if (selector.dataset.pcqtReady === '1' || !$) return;
        let cfg;
        try { cfg = JSON.parse(selector.dataset.config); } catch (_) { return; }
        if (!cfg || !Array.isArray(cfg.variations) || !cfg.attributes || !cfg.action || !cfg.nonce) return;

        // Enhance only the exact classic WooCommerce form that contains these
        // cards. Never hide the variation form or replace/re-style its button.
        const native = selector.closest('form.variations_form');
        if (!native || native.dataset.pcqtVariableReady === '1' ||
            String(native.getAttribute('data-product_id')) !== String(cfg.product)) return;
        const buttons = native.querySelectorAll('.single_add_to_cart_button');
        const variationFields = native.querySelectorAll('input[name="variation_id"]');
        const quantityFields = native.querySelectorAll('[name="quantity"]');
        if (buttons.length !== 1 || variationFields.length !== 1 || quantityFields.length > 1) return;
        const button = buttons[0];
        const variationId = variationFields[0];
        let quantity = quantityFields[0];
        if (quantity && (quantity.tagName !== 'INPUT' || quantity.disabled)) return;

        const chooseText = window.wc_add_to_cart_variation_params?.i18n_make_a_selection_text || cfg.choose;
        const attrs = Object.entries(cfg.attributes);
        if (!attrs.length) return;
        const nativeSelects = {};
        for (const [key] of attrs) {
            const fields = Array.from(native.querySelectorAll('select')).filter(s => s.name === key);
            if (fields.length !== 1) return;
            nativeSelects[key] = fields[0];
        }
        const variations = cfg.variations.filter(v => v.capacity > 0 && attrs.every(([key]) =>
            typeof v.attributes[key] === 'string' && v.attributes[key] !== ''));
        if (!variations.length) return;

        const offers = Array.from(selector.querySelectorAll('[data-offer]'));
        const message = selector.querySelector('[data-variation-message]');
        if (!message || !offers.length || !offers.some(o => Number(o.dataset.offer) === 1) ||
            offers.some(o => !o.querySelector('input[type=radio]') || !o.querySelector('.pcqt-tier-card') ||
                !o.querySelector('[data-variation-panel]'))) return;

        const stockCap = {};
        variations.forEach(v => {
            const cap = Number(v.stock_capacity ?? v.capacity);
            stockCap[v.stock_id] = stockCap[v.stock_id] === undefined ? cap : Math.min(stockCap[v.stock_id], cap);
        });
        let currentQty = 1;
        const remembered = [];
        let selected = [];
        let submitting = false;
        let submittedForm = null;
        let scheduled = false;

        function canUse(v, others) {
            return others.filter(x => x.id === v.id).length < v.capacity &&
                others.filter(x => x.stock_id === v.stock_id).length < stockCap[v.stock_id];
        }

        // Read only a confirmed native variation. Never guess the first pair or
        // activate a native variation that WooCommerce hasn't made purchasable.
        function nativeFirst() {
            if (button.disabled || button.classList.contains('disabled') ||
                button.classList.contains('wc-variation-selection-needed') ||
                button.classList.contains('wc-variation-is-unavailable')) return null;
            const id = Number(variationId.value);
            return variations.find(v => v.id === id &&
                attrs.every(([key]) => v.attributes[key] === nativeSelects[key].value)) || null;
        }

        function fill(qty, first = null) {
            const result = first ? [first] : [];
            for (let i = result.length; i < qty; i++) {
                const preferred = remembered[i];
                const match = preferred && variations.find(v => v.id === preferred.id && canUse(v, result));
                const next = match || (first && canUse(first, result) ? first : null) ||
                    variations.find(v => canUse(v, result));
                if (!next) return null;
                result.push(next);
            }
            return result;
        }

        function element(tag, cls, text) {
            const el = document.createElement(tag);
            if (cls) el.className = cls;
            if (text !== undefined) el.textContent = text;
            return el;
        }

        function setMessage(text) {
            message.hidden = !text;
            message.textContent = text || '';
        }

        // Native quantity is one because it describes the primary variation.
        // The multi-item request passes real per-unit variation IDs separately.
        function syncQuantity() {
            if (!quantity) return;
            quantity.value = '1';
        }

        function refresh() {
            syncQuantity();
            const first = nativeFirst();
            const next = first ? fill(currentQty, first) : null;
            selected = next || [];
            if (next) next.forEach((v, i) => { remembered[i] = v; });
            render(first);
        }

        function scheduleRefresh() {
            if (scheduled) return;
            scheduled = true;
            window.setTimeout(() => {
                scheduled = false;
                refresh();
            }, 0);
        }

        function render(first) {
            let panel = null;
            offers.forEach(offer => {
                const qty = Number(offer.dataset.offer);
                const radio = offer.querySelector('input[type=radio]');
                const label = offer.querySelector('.pcqt-tier-card');
                const body = offer.querySelector('[data-variation-panel]');
                const active = qty === currentQty;
                radio.checked = active;
                radio.disabled = !fill(qty, first);
                label.classList.toggle('is-disabled', radio.disabled);
                label.classList.toggle('is-selected', active);
                offer.classList.toggle('is-selected', active);
                body.hidden = !(active && qty > 1 && selected.length === currentQty && first);
                body.replaceChildren();
                if (!body.hidden) panel = body;
            });
            // One pair is exclusively the native WooCommerce selector/button.
            if (currentQty === 1) {
                setMessage('');
                return;
            }
            const valid = selected.length === currentQty && !!first;
            setMessage(valid ? '' : (first ? cfg.unavailable : chooseText));
            if (!panel || !valid) return;

            selected.forEach((v, i) => {
                const row = element('div', 'pcqt-variable-item');
                row.append(element('div', 'pcqt-variable-item-title',
                    cfg.itemLabel.replace(/\{quantity\}/g, String(i + 1))));
                attrs.forEach(([key, attr], attrIndex) => {
                    const fieldset = element('fieldset', 'pcqt-variable-attribute');
                    fieldset.append(element('legend', '', attr.label));
                    const choices = element('div', 'pcqt-variable-choices');
                    Object.entries(attr.options).forEach(([value, label]) => {
                        const option = element('button', 'pcqt-variable-choice', label);
                        option.type = 'button';
                        option.setAttribute('aria-pressed', String(v.attributes[key] === value));
                        option.dataset.slot = String(i);
                        option.dataset.attribute = key;
                        option.dataset.value = value;
                        const others = selected.filter((_, index) => index !== i);
                        let candidates;
                        if (i === 0) {
                            // Match other native attributes, so we never force a
                            // hidden/disabled or incompatible native option.
                            const available = Array.from(nativeSelects[key].options).some(o =>
                                o.value === value && !o.disabled);
                            candidates = available ? variations.filter(c =>
                                c.attributes[key] === value &&
                                attrs.every(([k]) => k === key || c.attributes[k] === v.attributes[k]) &&
                                canUse(c, others)) : [];
                        } else {
                            // Other units do not change the native variation.
                            candidates = variations.filter(c =>
                                c.attributes[key] === value &&
                                attrs.slice(0, attrIndex).every(([k]) => c.attributes[k] === v.attributes[k]) &&
                                canUse(c, others));
                        }
                        option.disabled = !candidates.length;
                        option.addEventListener('click', () => {
                            const chosen = candidates.find(c =>
                                attrs.every(([k]) => k === key || c.attributes[k] === v.attributes[k])) || candidates[0];
                            if (!chosen) return;
                            if (i === 0) {
                                if (nativeSelects[key].value === value) return;
                                nativeSelects[key].value = value;
                                // WooCommerce and native swatch plugins receive
                                // their ordinary select-change event.
                                $(nativeSelects[key]).trigger('change');
                                scheduleRefresh();
                            } else {
                                selected[i] = chosen;
                                remembered[i] = chosen;
                                render(nativeFirst());
                                const focus = Array.from(selector.querySelectorAll('.pcqt-variable-choice')).find(b =>
                                    b.dataset.slot === String(i) && b.dataset.attribute === key && b.dataset.value === value);
                                if (focus) focus.focus();
                            }
                        });
                        choices.append(option);
                    });
                    fieldset.append(choices);
                    row.append(fieldset);
                });
                panel.append(row);
            });
        }

        function submitMixed(event) {
            // Capture before the native single-variation handler or delegated
            // AJAX click handler can submit a second request. Single-pair flow
            // never enters this branch.
            event.preventDefault();
            event.stopImmediatePropagation();
            if (submitting) return;
            const first = nativeFirst();
            if (!first || selected.length !== currentQty || selected[0].id !== first.id ||
                selected.some((v, i) => !canUse(v, selected.filter((_, j) => j !== i)))) {
                refresh();
                setMessage(first ? cfg.unavailable : chooseText);
                return;
            }
            syncQuantity();
            if (typeof native.checkValidity === 'function' && !native.checkValidity()) {
                if (typeof native.reportValidity === 'function') native.reportValidity();
                return;
            }

            // A separate, non-nested POST includes only the PriceCue nonce, parent
            // and selected concrete variation IDs. Native add-to-cart fields are
            // deliberately excluded to prevent a second, ordinary WooCommerce add.
            const post = element('form');
            post.method = 'post';
            post.action = cfg.action;
            post.hidden = true;
            const add = (name, value) => {
                const input = element('input');
                input.type = 'hidden';
                input.name = name;
                input.value = String(value);
                post.append(input);
            };
            add('pcqt_variable_add', cfg.product);
            add('pcqt_variable_nonce', cfg.nonce);
            selected.forEach(v => add('pcqt_variations[]', v.id));
            document.body.append(post);
            submitting = true;
            submittedForm = post;
            try {
                HTMLFormElement.prototype.submit.call(post);
            } catch (_) {
                post.remove();
                submitting = false;
                submittedForm = null;
                setMessage(cfg.unavailable);
            }
        }

        offers.forEach(offer => {
            offer.querySelector('input[type=radio]').addEventListener('change', e => {
                if (!e.target.checked || e.target.disabled) return;
                currentQty = Number(offer.dataset.offer);
                refresh();
            });
        });

        // jQuery is required because WooCommerce/swatches can emit synthetic
        // change and variation events without a native DOM change event.
        $(native).on('change.pcqtVariable', 'select', scheduleRefresh);
        $(native).on('show_variation.pcqtVariable hide_variation.pcqtVariable found_variation.pcqtVariable ' +
            'reset_data.pcqtVariable woocommerce_variation_has_changed.pcqtVariable wc_variation_form.pcqtVariable',
            scheduleRefresh);
        $(native).on('change.pcqtVariable', 'input[name="variation_id"]', scheduleRefresh);
        native.addEventListener('click', e => {
            if (!button.contains(e.target)) return;
            if (currentQty > 1) submitMixed(e);
            else syncQuantity();
        }, true);
        native.addEventListener('submit', e => {
            if (currentQty > 1) submitMixed(e);
            else syncQuantity();
        }, true);

        window.addEventListener('pageshow', e => {
            if (!e.persisted) return;
            if (submittedForm) submittedForm.remove();
            submittedForm = null;
            submitting = false;
            refresh();
        });

        if (!quantity) {
            quantity = element('input');
            quantity.type = 'hidden';
            quantity.name = 'quantity';
            native.append(quantity);
        }
        refresh();
        const wrapper = quantity.closest('.quantity');
        (wrapper && native.contains(wrapper) && !wrapper.contains(selector) && !wrapper.contains(button)
            ? wrapper : quantity).classList.add('pcqt-quantity-hidden');
        selector.dataset.pcqtReady = '1';
        native.dataset.pcqtVariableReady = '1';
        selector.hidden = false;
    }

    const init = () => document.querySelectorAll('[data-pcqt-variable]').forEach(initialize);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})(window.jQuery);

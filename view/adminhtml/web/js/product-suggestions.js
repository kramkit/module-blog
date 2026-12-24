define(['mage/translate'], function ($t) {
    'use strict';

    return function (config, panel) {
        const form = panel.closest('[data-editor-form]');
        const manual = form?.querySelector('[data-picker-field="skus"] [data-picker-manual]');
        const scopes = form?.elements.namedItem('post[store_ids][]');
        if (!manual || !scopes || form.dataset.editable !== '1') {
            return;
        }

        const store = panel.querySelector('[data-match-store]');
        const find = panel.querySelector('[data-match-find]');
        const list = panel.querySelector('[data-match-items]');
        const apply = panel.querySelector('[data-match-apply]');
        const status = panel.querySelector('[data-match-status]');
        const fields = ['title', 'excerpt', 'body'].map((name) => form.elements.namedItem('post[' + name + ']'));
        let request;
        let items = [];
        let applying = false;

        function selections() {
            return [...scopes.selectedOptions].map((option) => option.value);
        }

        function refreshStores() {
            const available = selections();
            const all = available.includes('0');
            for (const option of store.options) {
                option.disabled = !all && !available.includes(option.value);
                option.hidden = option.disabled;
            }
            if (store.selectedOptions[0]?.disabled || !store.value) {
                store.value = [...store.options].find((option) => !option.disabled)?.value || '';
            }
            find.disabled = !store.value;
        }

        function clear() {
            request?.abort();
            request = null;
            items = [];
            list.replaceChildren();
            list.hidden = true;
            apply.hidden = true;
            status.textContent = '';
            find.disabled = !store.value;
        }

        function appendProducts(products) {
            const next = products.map(({value}) => '"' + value.replace(/"/g, '""') + '"').join(', ');
            manual.value = [manual.value.trim(), next].filter(Boolean).join(', ');
            applying = true;
            try {
                manual.dispatchEvent(new Event('input', {bubbles: true}));
                manual.dispatchEvent(new Event('change', {bubbles: true}));
            } finally {
                applying = false;
            }
            items = items.filter((item) => !products.includes(item));
            render();
            status.textContent = $t('%1 product(s) added. Save the article to keep your selections.').replace('%1', products.length);
            (list.querySelector('button') || find).focus();
        }

        function render() {
            list.replaceChildren();
            for (const item of items) {
                const row = document.createElement('li');
                const label = document.createElement('span');
                const details = document.createElement('small');
                const button = document.createElement('button');
                label.textContent = item.label;
                details.textContent = $t('SKU %1 · Matches %2')
                    .replace('%1', () => item.value).replace('%2', () => item.terms.join(', '));
                label.append(details);
                button.type = 'button';
                button.className = 'kkb-button';
                button.textContent = $t('Add');
                button.setAttribute('aria-label', $t('Add %1').replace('%1', () => item.label));
                button.addEventListener('click', () => appendProducts([item]));
                row.append(label, button);
                list.append(row);
            }
            list.hidden = !items.length;
            apply.hidden = !items.length;
        }

        find.addEventListener('click', async () => {
            clear();
            const current = new AbortController();
            request = current;
            find.disabled = true;
            status.textContent = $t('Matching products…');
            const data = new FormData();
            for (const field of fields) {
                data.set(field.name.slice(5, -1), field.value);
            }
            data.set('form_key', form.elements.namedItem('form_key').value);
            data.set('store_id', store.value);
            for (const scope of selections()) {
                data.append('store_ids[]', scope);
            }
            const selected = new FormData(form).getAll('post[skus][]');
            if (manual.name) {
                for (const match of manual.value.matchAll(/(?:^|,)\s*(?:"((?:[^"]|"")*)"(?=\s*(?:,|$))|([^,]*))/g)) {
                    const value = (match[1] === undefined ? match[2] : match[1].replace(/""/g, '"')).trim();
                    if (value) {
                        selected.push(value);
                    }
                }
            }
            for (const value of selected) {
                data.append('skus[]', value);
            }
            try {
                const response = await fetch(panel.dataset.url, {
                    method: 'POST', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'},
                    body: data, signal: current.signal
                });
                const result = await response.json();
                if (current.signal.aborted) {
                    return;
                }
                if (!response.ok) {
                    status.textContent = result.message || $t('Product suggestions are unavailable. Try again.');
                    return;
                }
                items = result.items;
                render();
                status.textContent = items.length ? $t('%1 suggestion(s) available.').replace('%1', items.length)
                    : $t('No matching products found.');
            } catch {
                if (!current.signal.aborted) {
                    status.textContent = $t('Product suggestions are unavailable. Try again.');
                }
            } finally {
                if (request === current) {
                    request = null;
                    find.disabled = !store.value;
                }
            }
        });
        apply.addEventListener('click', () => appendProducts(items));
        store.addEventListener('change', clear);
        scopes.addEventListener('change', () => {
            refreshStores();
            clear();
        });
        for (const field of fields) {
            field.addEventListener('input', clear);
        }
        manual.addEventListener('input', () => { if (!applying) { clear(); } });
        manual.addEventListener('change', () => { if (!applying) { clear(); } });
        refreshStores();
        panel.hidden = false;
    };
});

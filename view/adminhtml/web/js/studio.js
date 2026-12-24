(() => {
    'use strict';

    const allowed = new Set(('p div span br hr h2 h3 h4 ol ul li strong b em i u del blockquote pre code a img '
        + 'figure figcaption table thead tbody tr th td details summary sup sub mark caption tfoot dl dt dd small kbd').split(' '));
    const blocked = new Set('script style svg math template iframe object noscript form head'.split(' '));

    function safeUrl(input, allowAnchor = true) {
        const value = input.trim();
        if (/^\/(?!\/)[^\s\\]*$/.test(value) || (allowAnchor && /^#[a-z0-9_-]+$/i.test(value))) {
            return value;
        }
        if (!/^https?:\/\//i.test(value) || /[\s\\]/.test(value)) {
            return '';
        }
        try {
            const parsed = new URL(value);
            return parsed.hostname && !parsed.username && !parsed.password ? value : '';
        } catch {
            return '';
        }
    }

    function cleanedMarkup(html) {
        const input = document.createElement('template');
        const output = document.createElement('template');
        input.innerHTML = html;

        function copyChildren(source, target) {
            for (const child of source.childNodes) {
                if (child.nodeType === Node.TEXT_NODE) {
                    target.append(document.createTextNode(child.nodeValue));
                    continue;
                }
                const tag = child.localName;
                if (!tag || blocked.has(tag)) {
                    continue;
                }
                if (!allowed.has(tag)) {
                    copyChildren(child, target);
                    continue;
                }
                const element = output.content.ownerDocument.createElement(tag);
                if (tag === 'a') {
                    const href = safeUrl(child.getAttribute('href') || '');
                    if (href) {
                        element.setAttribute('href', href);
                    }
                    if (child.className === 'kkb-cta') {
                        element.className = 'kkb-cta';
                    }
                } else if (tag === 'img') {
                    const src = safeUrl(child.getAttribute('src') || '', false);
                    if (!src) {
                        continue;
                    }
                    element.setAttribute('src', src);
                    element.setAttribute('alt', child.getAttribute('alt') || '');
                    element.setAttribute('loading', 'lazy');
                }
                target.append(element);
                copyChildren(child, element);
            }
        }

        copyChildren(input.content, output.content);
        return output;
    }

    function setupBulk(workspace) {
        const form = workspace.querySelector('[data-bulk-form]');
        const master = form?.querySelector('[data-select-all]');
        if (!master) {
            return;
        }
        const checkboxes = [...form.querySelectorAll('input[name="selected[]"]')];
        master.disabled = !checkboxes.length;
        master.addEventListener('change', () => {
            checkboxes.forEach((item) => { item.checked = master.checked; });
        });
        for (const checkbox of checkboxes) {
            checkbox.addEventListener('change', () => {
                const count = checkboxes.filter((item) => item.checked).length;
                master.checked = count === checkboxes.length;
                master.indeterminate = count > 0 && !master.checked;
            });
        }
        form.addEventListener('submit', (event) => {
            if (!checkboxes.some((item) => item.checked)) {
                event.preventDefault();
                checkboxes[0]?.focus();
                return;
            }
            if (form.elements.operation.value === 'delete' && !window.confirm(form.dataset.bulkConfirm)) {
                event.preventDefault();
            }
        });
    }

    function parsePickerList(text) {
        return [...text.matchAll(/(?:^|,)\s*(?:"((?:[^"]|"")*)"(?=\s*(?:,|$))|([^,]*))/g)]
            .map(([, quoted, plain]) => quoted === undefined ? plain.trim() : quoted.replace(/""/g, '"'))
            .filter(Boolean);
    }

    function setupPicker(container, storeField) {
        const fieldName = 'post[' + container.dataset.pickerField + ']';
        const arrayName = fieldName + '[]';
        const manual = container.querySelector('[data-picker-manual]');
        const selectedList = container.querySelector('[data-picker-selected-list]');
        const query = container.querySelector('[data-picker-query]');
        const search = container.querySelector('[data-picker-search]');
        const resultsList = container.querySelector('[data-picker-results-list]');
        const status = container.querySelector('[data-picker-status]');
        const identity = (value) => container.dataset.pickerType === 'product'
            ? value.toLowerCase() : value.replace(/^0+(?=\d)/, '');
        let values = [];
        const records = new Map();
        const payload = document.createElement('span');
        payload.hidden = true;
        container.append(payload);
        manual.removeAttribute('name');
        let searchTimer;
        let searchRequest;

        function describe(template, label) {
            return template.replace('%1', () => label);
        }

        function labelOf(value) {
            const item = records.get(identity(value));
            return item && item.label !== value ? item.label + ' (' + value + ')' : value;
        }

        function renderSelected() {
            selectedList.replaceChildren();
            payload.replaceChildren();
            selectedList.hidden = values.length === 0;
            values.forEach((value, index) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = arrayName;
                input.value = value;
                payload.append(input);

                const item = document.createElement('li');
                const label = document.createElement('span');
                label.textContent = labelOf(value);
                item.append(label);
                for (const [action, text, template, disabled] of [
                    ['up', '↑', container.dataset.pickerUp, index === 0],
                    ['down', '↓', container.dataset.pickerDown, index === values.length - 1],
                    ['remove', '×', container.dataset.pickerRemove, false]
                ]) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.dataset.index = String(index);
                    button.dataset.action = action;
                    button.textContent = text;
                    button.disabled = disabled;
                    button.setAttribute('aria-label', describe(template, label.textContent));
                    item.append(button);
                }
                selectedList.append(item);
            });
        }

        function setValues(next, updateManual = true) {
            const distinct = new Map();
            for (const candidate of next.map(String)) {
                const value = candidate.trim();
                if (value && !distinct.has(identity(value))) {
                    distinct.set(identity(value), value);
                }
            }
            values = [...distinct.values()];
            if (updateManual) {
                manual.value = values.map((value) => /[,"]/.test(value) ? '"' + value.replace(/"/g, '""') + '"' : value).join(', ');
            }
            renderSelected();
        }

        function activeStoreId() {
            const ids = [...storeField.selectedOptions].map((option) => option.value);
            return ids.length === 1 && ids[0] !== '0' ? ids[0] : '';
        }

        async function fetchItems(params, signal) {
            const url = new URL(container.dataset.pickerUrl, window.location.href);
            url.searchParams.set('type', container.dataset.pickerType);
            if (activeStoreId()) {
                url.searchParams.set('store_id', activeStoreId());
            }
            for (const [name, value] of params) {
                url.searchParams.append(name, value);
            }
            const response = await fetch(url, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}, signal});
            if (!response.ok) {
                throw new Error('Suggestion request failed');
            }
            const {items} = await response.json();
            return items.filter((item) => typeof item.value === 'string' && typeof item.label === 'string');
        }

        async function loadLabels() {
            const missing = values.filter((value) => !records.has(identity(value))).slice(0, 12);
            if (!query || !missing.length) {
                return;
            }
            try {
                const items = await fetchItems(missing.map((value) => ['values[]', value]));
                for (const item of items) {
                    records.set(identity(item.value), item);
                }
                if (!selectedList.contains(document.activeElement)) {
                    renderSelected();
                }
            } catch {
                // Stored IDs and SKUs remain available for manual entry.
            }
        }

        function resetSearch() {
            window.clearTimeout(searchTimer);
            searchRequest?.abort();
            resultsList?.replaceChildren();
            if (resultsList) {
                resultsList.hidden = true;
            }
            status.textContent = '';
        }

        async function find() {
            resetSearch();
            const term = query.value.trim();
            if (!term) {
                return;
            }
            const request = new AbortController();
            searchRequest = request;
            status.textContent = container.dataset.pickerLoading;
            try {
                const items = (await fetchItems([['q', term]], request.signal)).filter((item) => {
                    return !values.some((value) => identity(value) === identity(item.value));
                });
                if (request.signal.aborted) {
                    return;
                }
                status.textContent = items.length ? describe(container.dataset.pickerResults, items.length) : container.dataset.pickerEmpty;
                resultsList.hidden = !items.length;
                for (const item of items) {
                    const result = document.createElement('li');
                    const button = document.createElement('button');
                    const detail = document.createElement('small');
                    button.type = 'button';
                    button.append(document.createTextNode(item.label));
                    detail.textContent = item.detail;
                    button.append(detail);
                    button.addEventListener('click', () => {
                        records.set(identity(item.value), item);
                        setValues([...values, item.value]);
                        query.value = '';
                        resetSearch();
                        status.textContent = describe(container.dataset.pickerAdded, labelOf(item.value));
                        query.focus();
                        manual.dispatchEvent(new Event('change', {bubbles: true}));
                    });
                    result.append(button);
                    resultsList.append(result);
                }
            } catch {
                if (!request.signal.aborted) {
                    status.textContent = container.dataset.pickerError;
                }
            }
        }

        if (query) {
            search.hidden = false;
            container.querySelector('[data-picker-label]').htmlFor = query.id;
            container.querySelector('[data-picker-manual-label]').hidden = false;
            container.querySelector('[data-picker-run]').addEventListener('click', find);
            query.addEventListener('input', () => {
                resetSearch();
                if (query.value.trim().length >= 2) {
                    searchTimer = window.setTimeout(find, 280);
                }
            });
            query.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    find();
                } else if (event.key === 'Escape') {
                    resetSearch();
                } else if (event.key === 'ArrowDown' && !resultsList.hidden) {
                    event.preventDefault();
                    resultsList.querySelector('button')?.focus();
                }
            });
            resultsList.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    resetSearch();
                    query.focus();
                }
            });
            storeField.addEventListener('change', resetSearch);
        }

        selectedList.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-action]');
            if (!button) {
                return;
            }
            let index = Number(button.dataset.index);
            const action = button.dataset.action;
            if (action === 'remove') {
                const [removed] = values.splice(index, 1);
                status.textContent = describe(container.dataset.pickerRemoved, labelOf(removed));
                index = Math.min(index, values.length - 1);
            } else {
                const neighbor = index + (action === 'up' ? -1 : 1);
                [values[index], values[neighbor]] = [values[neighbor], values[index]];
                index = neighbor;
            }
            setValues(values);
            const row = selectedList.children[index];
            const next = row?.querySelector('[data-action="' + action + '"]:not(:disabled)') || row?.querySelector('[data-action="remove"]');
            (next || query || manual).focus();
            manual.dispatchEvent(new Event('change', {bubbles: true}));
        });
        manual.addEventListener('input', () => setValues(parsePickerList(manual.value), false));
        manual.addEventListener('blur', () => loadLabels());
        setValues(JSON.parse(container.dataset.pickerValues));
        loadLabels();

        return {
            restore(fields) {
                const savedValues = fields.filter(([name]) => name === arrayName).map(([, value]) => value);
                const legacy = fields.find(([name]) => name === fieldName);
                setValues(legacy ? parsePickerList(legacy[1]) : savedValues);
                loadLabels();
            }
        };
    }

    function setupRecovery(workspace, form, field, pickers, onRecover) {
        const storagePrefix = 'kramkit.blog.draft.v1:' + window.location.pathname.split('/kkblog/')[0] + ':';
        const key = storagePrefix + form.dataset.draftScope;
        const newKey = key.replace(/:[0-9]+$/, ':0');
        const notice = workspace.querySelector('[data-recovery]');
        const isArticleField = name => name === 'visual_block' || (name?.startsWith('post[') && name !== 'post[version]');
        const snapshot = () => [...new FormData(form)].filter(([name]) => isArticleField(name));
        const editionPanel = workspace.querySelector('#store-view-editions');
        if (editionPanel) {
            const initial = JSON.stringify(snapshot());
            editionPanel.addEventListener('submit', event => {
                if (JSON.stringify(snapshot()) !== initial || form.dataset.pendingEdits === '1') {
                    event.preventDefault();
                    const warning = editionPanel.querySelector('[data-save-edition-edits]');
                    warning.hidden = false;
                    warning.focus();
                }
            });
        }
        const timestampLimit = Date.now() - 7 * 86400000;
        let timer = null;

        function read(storageKey) {
            try {
                const stored = JSON.parse(localStorage.getItem(storageKey));
                if (stored?.savedAt >= timestampLimit && Array.isArray(stored.fields)) {
                    return stored;
                }
                localStorage.removeItem(storageKey);
            } catch {
                // The editor also works when browser storage is unavailable.
            }
            return null;
        }

        function erase(storageKey) {
            try {
                localStorage.removeItem(storageKey);
            } catch {
                // Browser privacy settings may prevent access to local storage.
            }
        }

        let recovery = read(key);
        if (form.dataset.saved === '1') {
            for (const [savedKey, stored] of [[key, recovery], [newKey, read(newKey)]]) {
                if (stored?.pending && Number(stored.version) < Number(form.dataset.version)
                    && stored.fields.some(([name, value]) => name === 'post[title]' && value.trim() === field('title').value)) {
                    erase(savedKey);
                    if (savedKey === key) {
                        recovery = null;
                    }
                }
            }
        }

        if (recovery) {
            notice.hidden = false;
            if (recovery.version !== form.dataset.version) {
                notice.querySelector('[data-recovery-message]').textContent = form.dataset.recoveryConflict;
            }
            notice.querySelector('[data-discard-recovery]').addEventListener('click', () => {
                erase(key);
                notice.hidden = true;
            });
            notice.querySelector('[data-recover]').addEventListener('click', () => {
                const controls = [...form.elements].filter((control) => isArticleField(control.name)
                    && !control.disabled && !control.closest('[data-picker]'));
                for (const control of controls) {
                    const values = recovery.fields.filter(([name]) => name === control.name).map(([, value]) => value);
                    if (control.type === 'checkbox') {
                        control.checked = values.includes(control.value);
                    } else if (control.multiple) {
                        const ordered = values.map((value) => [...control.options].find((option) => option.value === value));
                        for (const option of [...control.options]) {
                            option.selected = values.includes(option.value);
                        }
                        for (const option of ordered.filter(Boolean).reverse()) {
                            control.prepend(option);
                        }
                    } else if (values.length && (control.tagName !== 'SELECT'
                        || [...control.options].some((option) => option.value === values[0]))) {
                        control.value = values[0];
                    }
                }
                pickers.forEach((picker) => picker.restore(recovery.fields));
                notice.hidden = true;
                onRecover();
                schedule();
                field('title').focus();
            });
        }

        function save(pending) {
            const fields = snapshot();
            try {
                localStorage.setItem(key, JSON.stringify({fields, pending, version: form.dataset.version, savedAt: Date.now()}));
            } catch {
                // The server can save the form normally if local storage is full or disabled.
            }
        }

        function schedule() {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => { timer = null; save(false); }, 400);
        }

        function recordEdit(event) {
            if (isArticleField(event.target.name) || event.target.matches('[data-picker-manual]')) {
                schedule();
            }
        }
        form.addEventListener('input', recordEdit);
        form.addEventListener('change', recordEdit);
        form.addEventListener('submit', (event) => {
            if (!event.defaultPrevented) {
                window.clearTimeout(timer);
                timer = null;
                save(true);
            }
        });
        window.addEventListener('pagehide', () => {
            if (timer !== null) {
                save(false);
            }
        });
    }

    function setupEditor(workspace) {
        const form = workspace.querySelector('[data-editor-form]');
        if (!form) {
            return;
        }
        const editable = form.dataset.editable === '1';
        const field = (name) => form.elements.namedItem('post[' + name + ']') || form.elements.namedItem('post[' + name + '][]');
        const source = field('body');
        const dialog = workspace.querySelector('[data-preview-dialog]');
        const previewButton = workspace.querySelector('[data-preview-button]');
        let uploadPending = 0;
        let builder = null;
        let lastBody = null;
        let hasBody = false;

        function checklist() {
            const box = form.querySelector('[data-checklist]');
            box.hidden = false;
            if (source.value !== lastBody) {
                lastBody = source.value;
                const body = cleanedMarkup(lastBody).content;
                hasBody = Boolean(body.textContent.trim() || body.querySelector('img'));
            }
            const checks = {
                title: field('title').value.trim(),
                body: hasBody,
                store_ids: field('store_ids').selectedOptions.length,
                meta_description: field('meta_description').value.trim(),
                image_alt: !field('image').value.trim() || field('image_alt').value.trim()
            };
            for (const item of box.querySelectorAll('[data-check]')) {
                const ready = Boolean(checks[item.dataset.check]);
                item.classList.toggle('is-ready', ready);
                item.lastElementChild.textContent = ready ? item.parentElement.dataset.ready : item.parentElement.dataset.incomplete;
            }
        }

        if (typeof dialog.showModal === 'function') {
            previewButton.hidden = false;
            previewButton.addEventListener('click', () => {
                dialog.querySelector('[data-preview-title]').textContent = field('title').value;
                dialog.querySelector('[data-preview-excerpt]').textContent = field('excerpt').value;
                dialog.querySelector('[data-preview-body]').replaceChildren(cleanedMarkup(source.value).content);
                dialog.showModal();
            });
            dialog.querySelector('[data-preview-close]').addEventListener('click', () => dialog.close());
        }

        if (!editable) {
            return;
        }
        async function requestImage(file, feedback) {
            const data = new FormData();
            data.append('form_key', form.elements.form_key.value);
            data.append('image', file);
            uploadPending += 1;
            feedback.textContent = form.dataset.uploading;
            try {
                const response = await fetch(form.dataset.uploadUrl, {
                    method: 'POST', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}, body: data
                });
                const result = await response.json();
                if (!response.ok || !result.path) {
                    feedback.textContent = result.message || form.dataset.uploadFailed;
                    return null;
                }
                feedback.textContent = form.dataset.uploaded;
                return result;
            } catch {
                feedback.textContent = form.dataset.uploadFailed;
                return null;
            } finally {
                uploadPending -= 1;
            }
        }

        const cover = form.querySelector('[data-image-upload="cover"]');
        const coverFeedback = cover.closest('section').querySelector('[data-upload-feedback]');
        cover.closest('label').hidden = false;
        async function uploadCover(file, feedback) {
            if (cover.disabled) {
                feedback.textContent = form.dataset.uploading;
                return false;
            }
            cover.disabled = true;
            const result = await requestImage(file, feedback);
            cover.disabled = false;
            if (!result) {
                return false;
            }
            const image = field('image');
            image.value = result.path;
            image.dispatchEvent(new Event('input', {bubbles: true}));
            const thumb = cover.closest('section').querySelector('.kkb-cover-thumb');
            if (typeof result.url === 'string' && safeUrl(result.url, false)) {
                thumb.src = result.url;
                thumb.hidden = false;
            }
            return true;
        }
        cover.addEventListener('change', async () => {
            const file = cover.files[0];
            cover.value = '';
            if (file) {
                await uploadCover(file, coverFeedback);
            }
        });

        for (const controls of form.querySelectorAll('[data-reorder-controls]')) {
            controls.hidden = false;
            const select = controls.parentElement.querySelector('select');
            controls.addEventListener('click', (event) => {
                const direction = event.target.dataset.moveOption;
                if (!direction) {
                    return;
                }
                const selected = [...select.selectedOptions];
                for (const option of direction === 'up' ? selected : selected.reverse()) {
                    const neighbor = direction === 'up' ? option.previousElementSibling : option.nextElementSibling;
                    if (neighbor && !neighbor.selected) {
                        direction === 'up' ? neighbor.before(option) : neighbor.after(option);
                    }
                }
                select.dispatchEvent(new Event('change', {bubbles: true}));
            });
        }
        form.addEventListener('submit', (event) => {
            if (uploadPending || (builder && !builder.validate())) {
                event.preventDefault();
                if (uploadPending) {
                    const feedback = form.querySelector('[data-builder-feedback]');
                    feedback.textContent = form.dataset.uploading;
                    feedback.scrollIntoView({block: 'nearest'});
                }
            }
        });
        form.addEventListener('input', (event) => {
            if (!event.target.matches('[data-picker-query]')) {
                checklist();
            }
        });
        form.addEventListener('change', checklist);
        checklist();
        const pickers = [...form.querySelectorAll('[data-picker]')].map((container) => setupPicker(container, field('store_ids')));
        setupRecovery(workspace, form, field, pickers, () => { builder?.restore(); checklist(); });
        if (typeof require === 'function') {
            require(['KramKit_Blog/js/editor'], (initializeEditor) => {
                builder = initializeEditor(form, source, field, safeUrl, cleanedMarkup, requestImage, uploadCover);
            }, () => {
                // The HTML field remains the editor when the enhanced asset does not load.
            });
        }
    }

    function initialize() {
        for (const workspace of document.querySelectorAll('[data-kkb-studio]')) {
            for (const form of workspace.querySelectorAll('[data-confirm]')) {
                form.addEventListener('submit', (event) => {
                    if (!window.confirm(form.dataset.confirm)) {
                        event.preventDefault();
                    }
                });
            }
            setupBulk(workspace);
            setupEditor(workspace);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, {once: true});
    } else {
        initialize();
    }
})();

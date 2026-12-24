(() => {
    'use strict';

    const historyLimit = 150;

    function readSteps(storage, key) {
        let raw;
        try {
            raw = window[storage].getItem(key);
        } catch {
            return undefined; // The browser has disabled this storage area.
        }
        if (!raw) return null;
        try {
            const ids = JSON.parse(raw);
            if (Array.isArray(ids)) {
                return new Set(ids.slice(-historyLimit).filter(id =>
                    typeof id === 'string' && /^\d+-\d+$/.test(id)
                ));
            }
        } catch {
            // Replace a damaged record on the next change.
        }
        return null;
    }

    function writeSteps(storage, key, value) {
        try {
            window[storage].setItem(key, value);
            return true;
        } catch {
            return false;
        }
    }

    function readingPath(root) {
        const key = 'kramkit-blog:steps:' + root.dataset.kkPath;
        const steps = Array.from(root.querySelectorAll('[data-step]'));
        const status = root.querySelector('[data-path-status]');
        const notice = root.querySelector('[data-path-notice]');
        const meter = root.querySelector('progress');
        let completed = new Set();
        let scope = 'local';

        function restore() {
            if (scope === 'page') return;
            // A tab snapshot can be newer than the last successful local write, even if empty.
            const tab = readSteps('sessionStorage', key);
            if (tab) {
                completed = tab;
                scope = 'tab';
                return;
            }
            const saved = readSteps('localStorage', key);
            if (saved === undefined) {
                scope = tab === undefined ? 'page' : 'tab';
                return;
            }
            completed = saved || new Set();
            scope = 'local';
        }

        function save() {
            if (scope === 'page') return;
            const value = JSON.stringify(Array.from(completed).slice(-historyLimit));
            if (scope === 'local' && writeSteps('localStorage', key, value)) return;
            scope = writeSteps('sessionStorage', key, value) ? 'tab' : 'page';
        }

        function render() {
            let count = 0;
            let minutes = 0;
            steps.forEach(box => {
                box.checked = completed.has(box.dataset.step);
                if (box.checked) count++;
                else minutes += Number(box.dataset.minutes);
            });
            meter.value = count;
            status.textContent = count === steps.length ? root.dataset.complete : root.dataset.remaining
                .replace('%1', String(count)).replace('%2', String(steps.length)).replace('%3', String(minutes));
            if (notice) {
                const message = notice.dataset[scope] || '';
                if (notice.textContent !== message) notice.textContent = message;
            }
        }

        root.addEventListener('change', event => {
            const box = event.target;
            if (!steps.includes(box)) return;
            restore();
            if (box.checked) completed.add(box.dataset.step);
            else completed.delete(box.dataset.step);
            save();
            render();
            document.dispatchEvent(new CustomEvent('kkblog:read', {
                detail: {key, step: box.dataset.step, read: box.checked, scope}
            }));
        });
        document.addEventListener('kkblog:read', event => {
            if (event.detail?.key !== key) return;
            if (event.detail.scope === 'page' || event.detail.scope === 'tab') scope = event.detail.scope;
            if (!steps.some(box => box.dataset.step === event.detail.step)) return;
            if (event.detail.read) completed.add(event.detail.step);
            else completed.delete(event.detail.step);
            render();
        });
        window.addEventListener('storage', event => {
            if (event.key === key || event.key === null) {
                restore();
                render();
            }
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted) {
                restore();
                render();
            }
        });
        restore();
        render();
    }

    function stylesheet(href) {
        if (!href || Array.from(document.querySelectorAll('link[rel="stylesheet"]')).some(link => link.href === href)) return;
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;
        document.head.appendChild(link);
    }

    function display(slot, html) {
        if (!html || !slot.isConnected) return;
        const template = document.createElement('template');
        template.innerHTML = html;
        if (!template.content.querySelector('.kkb-strip')) return;
        stylesheet(slot.dataset.styles);
        stylesheet(slot.dataset.widgetStyles);
        const path = template.content.querySelector('[data-kk-path]');
        if (path) {
            stylesheet(slot.dataset.pathStyles);
            readingPath(path);
        }
        slot.replaceChildren(template.content);
        slot.hidden = false;
    }

    const request = url => fetch(url, {credentials: 'same-origin', redirect: 'error'});

    async function single(item) {
        try {
            const response = await request(item.url);
            if (!response.ok || response.headers.get('X-KramKit-Content') !== 'articles') return;
            const html = await response.text();
            item.slots.forEach(slot => display(slot, html));
        } catch {
            // An optional placement must never interrupt the rest of the page.
        }
    }

    function combined(base, items, path) {
        const url = new URL(base);
        url.searchParams.set('batch', JSON.stringify(items.map(item => item.options)));
        if (path) {
            url.searchParams.set('path_ids', path.url.searchParams.get('article_ids'));
            url.searchParams.set('path_title', path.url.searchParams.get('title') || '');
        }
        return url;
    }

    async function group(base, items, path) {
        if (items.length === 1 && !path) return single(items[0]);
        let pendingPath = path;
        try {
            const response = await request(combined(base, items, path));
            if (response.status === 414 || (response.ok && response.headers.get('X-KramKit-Content') === 'articles')) {
                // A short URL limit or a previously deployed endpoint can still serve individual fragments.
                items.forEach(single);
                return;
            }
            if (!response.ok || response.headers.get('X-KramKit-Content') !== 'widgets') return;
            const fragments = await response.json();
            if (!Array.isArray(fragments)) return;
            if (path && fragments.length === items.length + 1) {
                const html = fragments.pop();
                if (typeof html === 'string') {
                    path.slots.forEach(slot => display(slot, html));
                    pendingPath = null;
                }
            }
            if (fragments.length !== items.length) return;
            fragments.forEach((html, i) => {
                if (typeof html === 'string') items[i].slots.forEach(slot => display(slot, html));
            });
        } catch {
            // Never reuse a previous page's response or another store's content.
        } finally {
            // Preserve a path if a widget fails or an older server returns only the widget list.
            if (pendingPath) single(pendingPath);
        }
    }

    // Only coalesce identical URLs during this render. Every placement keeps its own controls.
    const distinct = new Map();
    document.querySelectorAll('[data-kkblog-selection]:not([data-kkblog-bound])').forEach(slot => {
        slot.dataset.kkblogBound = '1';
        let url;
        try {
            url = new URL(slot.dataset.kkblogSelection, document.baseURI);
        } catch {
            return;
        }
        if (url.origin !== location.origin) return;
        if (!distinct.has(url.href)) distinct.set(url.href, {url, slots: []});
        distinct.get(url.href).slots.push(slot);
    });
    const batches = new Map();
    const paths = [];
    for (const item of distinct.values()) {
        if (item.slots[0].dataset.pathBatch && item.url.searchParams.get('selection') === 'path'
            && item.url.searchParams.has('article_ids') && !item.url.searchParams.has('sku') && !item.url.searchParams.has('q')) {
            paths.push(item);
            continue;
        }
        if (!item.slots[0].dataset.widgetStyles || !item.url.searchParams.has('widget')) {
            single(item);
            continue;
        }
        // Keep the entire store URL, including any store switch parameter, outside the per-widget options.
        const url = new URL(item.url);
        item.options = {};
        for (const key of ['widget', 'selection', 'term_id', 'article_id', 'article_ids', 'limit', 'title']) {
            if (url.searchParams.has(key)) item.options[key] = url.searchParams.get(key);
            url.searchParams.delete(key);
        }
        const current = batches.get(url.href) || [];
        if (current.length && (current.length === 12 || combined(url, [...current, item]).href.length > 3600)) {
            group(url.href, current);
            batches.set(url.href, [item]);
        } else {
            current.push(item);
            batches.set(url.href, current);
        }
    }
    // Match the exact scoped endpoint generated by Magento. A path alone keeps its original URL.
    const companions = new Map();
    for (const path of paths) {
        const base = path.slots[0].dataset.pathBatch;
        const items = batches.get(base);
        if (items && !companions.has(base) && combined(base, items, path).href.length <= 3600) {
            companions.set(base, path);
        } else {
            single(path);
        }
    }
    batches.forEach((items, base) => group(base, items, companions.get(base)));
})();

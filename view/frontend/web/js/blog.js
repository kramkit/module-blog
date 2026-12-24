(() => {
    'use strict';

    function readStorage(key) {
        try {
            const value = JSON.parse(localStorage.getItem(key) || '[]');
            return Array.isArray(value) ? value : [];
        } catch {
            return [];
        }
    }

    function writeStorage(key, value) {
        try {
            localStorage.setItem(key, JSON.stringify(value));
            return true;
        } catch {
            return false;
        }
    }

    function articleUrl(value) {
        try {
            const url = new URL(value, location.href);
            if (url.origin === location.origin && ['http:', 'https:'].includes(url.protocol)) {
                return url.href;
            }
        } catch {
            return '';
        }
        return '';
    }

    function readingList(root, status, store) {
        const library = root.querySelector('[data-kk-library]');
        const controls = Array.from(root.querySelectorAll('[data-kk-save]'));
        const list = library.querySelector('[data-kk-saved-list]');
        const counter = library.querySelector('[data-kk-saved-count]');
        const empty = library.querySelector('[data-kk-no-saves]');
        const key = 'kramkit-blog:bookmarks:' + store;
        const maxBookmarks = 100;
        let entries = getEntries();

        function getEntries() {
            return readStorage(key).filter(item =>
                item && typeof item.id === 'string' && typeof item.title === 'string'
                    && typeof item.url === 'string' && articleUrl(item.url)
            ).slice(0, maxBookmarks);
        }

        function render() {
            const links = entries.map(item => {
                const row = document.createElement('li');
                const link = document.createElement('a');
                const remove = document.createElement('button');
                link.href = articleUrl(item.url);
                link.textContent = item.title;
                remove.className = 'kkb-text-link';
                remove.type = 'button';
                remove.textContent = library.dataset.removeText;
                remove.setAttribute('aria-label', root.dataset.remove.replace('%1', () => item.title));
                remove.addEventListener('click', () => {
                    update(entries.filter(entry => entry.id !== item.id));
                    (list.querySelector('button') || library.querySelector('summary')).focus();
                });
                row.append(link, remove);
                return row;
            });

            list.replaceChildren(...links);
            counter.textContent = String(entries.length);
            empty.hidden = entries.length > 0;
            controls.forEach(button => {
                const saved = entries.some(entry => entry.id === button.dataset.id);
                button.setAttribute('aria-pressed', String(saved));
                button.title = saved ? button.dataset.removeTitle : button.dataset.saveTitle;
            });
        }

        function update(next, message = '') {
            entries = next.slice(0, maxBookmarks);
            const stored = writeStorage(key, entries);
            status.textContent = stored ? message : root.dataset.storageError;
            render();
        }

        controls.forEach(button => {
            const url = articleUrl(button.dataset.url);
            if (!url) {
                return;
            }
            button.hidden = false;
            button.addEventListener('click', () => {
                const {id, title, saved, removed} = button.dataset;
                const withoutItem = entries.filter(entry => entry.id !== id);
                if (withoutItem.length !== entries.length) {
                    update(withoutItem, removed);
                    return;
                }
                update([{id, title, url}, ...entries], saved);
            });
        });

        window.addEventListener('storage', event => {
            if (event.key === key || event.key === null) {
                entries = getEntries();
                render();
            }
        });
        library.hidden = false;
        render();
    }

    function setupMenus(root) {
        const menus = Array.from(root.querySelectorAll('.kkb-masthead details, .kkb-share, .kkb-topics details'));
        menus.forEach(menu => menu.addEventListener('toggle', () => {
            if (menu.open) {
                menus.forEach(other => {
                    if (other !== menu) {
                        other.open = false;
                    }
                });
            }
        }));

        document.addEventListener('click', event => {
            menus.forEach(menu => {
                if (menu.open && !menu.contains(event.target)) {
                    menu.open = false;
                }
            });
        });

        root.addEventListener('keydown', event => {
            if (event.key !== 'Escape') {
                return;
            }
            const menu = menus.find(item => item.open && item.contains(event.target));
            if (menu) {
                menu.open = false;
                menu.querySelector('summary').focus();
                event.preventDefault();
            }
        });
    }

    function setupShare(root) {
        const copy = root.querySelector('[data-kk-copy]');
        if (!copy) {
            return;
        }

        const url = root.querySelector('#kkb-share-url');
        const result = root.querySelector('[data-kk-copy-result]');
        copy.hidden = false;
        copy.addEventListener('click', async () => {
            result.hidden = false;
            if (navigator.clipboard) {
                try {
                    await navigator.clipboard.writeText(url.value);
                    result.textContent = copy.dataset.copied;
                    return;
                } catch {
                    // The focused URL field also works when clipboard access is blocked.
                }
            }
            url.focus();
            url.select();
            result.textContent = copy.dataset.fallback;
        });
    }

    function setupReplies(root) {
        const form = root.querySelector('[data-kk-comment-form]');
        if (!form) {
            return;
        }

        const note = form.querySelector('[data-kk-reply-note]');
        const label = note.querySelector('[data-kk-reply-label]');
        const cancel = note.querySelector('[data-kk-cancel-reply]');
        const parent = form.elements.parent_id;
        let trigger = null;

        root.querySelectorAll('[data-kk-reply]').forEach(button => {
            button.hidden = false;
            button.addEventListener('click', () => {
                trigger = button;
                parent.value = button.dataset.id;
                label.textContent = button.dataset.label;
                note.hidden = false;
                form.elements.name.focus({preventScroll: true});
                note.scrollIntoView({block: 'center'});
            });
        });

        cancel.addEventListener('click', () => {
            note.hidden = true;
            parent.value = '0';
            trigger?.focus();
        });
    }

    function readingProgress(root, store) {
        const article = root.querySelector('[data-kk-article]');
        if (!article) {
            return;
        }

        const body = article.querySelector('[data-kk-reading]');
        const bar = article.querySelector('[data-kk-reading-bar]');
        const progress = bar.querySelector('[data-kk-progress]');
        const resume = article.querySelector('[data-kk-resume]');
        const key = 'kramkit-blog:reading:' + store;
        const id = article.dataset.id;
        const saved = readStorage(key).find(entry => entry && entry.id === id);
        const headings = Array.from(article.querySelectorAll('.kkb-toc a')).map(link => ({
            link,
            heading: document.getElementById(link.getAttribute('href').slice(1))
        })).filter(item => item.heading);
        let active = null;
        let frame = 0;
        let timer = 0;
        let shouldSave = false;
        let initialScroll = window.scrollY;

        function measure() {
            const bounds = body.getBoundingClientRect();
            const offset = Math.min(window.innerHeight * .24, 180);
            const length = Math.max(bounds.height - window.innerHeight + offset, 1);
            return {bounds, offset, length};
        }

        function paint() {
            frame = 0;
            const {bounds, offset, length} = measure();
            progress.value = Math.max(0, Math.min(100, Math.round(100 * (offset - bounds.top) / length)));
            const current = headings.reduce((last, item) =>
                item.heading.getBoundingClientRect().top <= offset ? item : last, null);
            if (current !== active) {
                active?.link.removeAttribute('aria-current');
                current?.link.setAttribute('aria-current', 'location');
                active = current;
            }
        }

        function persist() {
            clearTimeout(timer);
            if (!shouldSave) {
                return;
            }
            paint();
            if (progress.value < 2) {
                return;
            }
            const entries = readStorage(key).filter(entry => entry && entry.id !== id);
            if (progress.value < 99) {
                entries.unshift({id, percent: progress.value});
            }
            writeStorage(key, entries.slice(0, 60));
            shouldSave = false;
        }

        function queuePaint() {
            if (!frame) {
                frame = requestAnimationFrame(paint);
            }
        }

        bar.hidden = false;
        paint();
        if (saved && Number.isFinite(saved.percent) && saved.percent >= 2 && saved.percent < 99 && !location.hash) {
            resume.hidden = false;
            resume.addEventListener('click', () => {
                const {bounds, offset, length} = measure();
                const position = window.scrollY + bounds.top - offset + length * saved.percent / 100;
                body.setAttribute('tabindex', '-1');
                body.focus({preventScroll: true});
                window.scrollTo({top: position});
                resume.hidden = true;
            });
        }

        window.addEventListener('scroll', () => {
            queuePaint();
            if (window.scrollY !== initialScroll) {
                initialScroll = window.scrollY;
                shouldSave = true;
                clearTimeout(timer);
                timer = setTimeout(persist, 220);
            }
        }, {passive: true});
        window.addEventListener('resize', queuePaint);
        window.addEventListener('pagehide', persist);
        if ('ResizeObserver' in window) {
            new ResizeObserver(queuePaint).observe(body);
        }
    }

    function init() {
        document.querySelectorAll('[data-kk-blog]').forEach(root => {
            const store = new URL(root.dataset.home, location.href).pathname;
            const status = root.querySelector('[data-kk-status]');
            readingList(root, status, store);
            setupMenus(root);
            setupShare(root);
            setupReplies(root);
            readingProgress(root, store);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, {once: true});
    } else {
        init();
    }
})();

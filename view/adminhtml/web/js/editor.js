define(['mage/translate'], function ($t) {
    'use strict';

    const emptyTags = new Set('area base br col embed hr img input link meta param source track wbr'.split(' '));
    const rawTextTags = new Set('script style textarea title xmp iframe plaintext noscript noembed noframes'.split(' '));
    const headings = new Set(['h2', 'h3', 'h4']);
    const prose = new Set(['p', ...headings, 'blockquote']);
    const inline = new Set('strong b em i u del code a br sup sub mark small kbd'.split(' '));
    const maxBlocks = 150;

    function element(tag, classes, text) {
        const node = document.createElement(tag);
        if (classes) {
            node.className = classes;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function escape(value) {
        return value.replace(/[&<>"']/g, (character) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;',
            '"': '&quot;', "'": '&#39;'}[character]));
    }

    function segments(html) {
        const parts = [];
        const tags = /<!--[\s\S]*?-->|<\/?([a-z][a-z0-9:-]*)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^'"<>])*>/gi;
        const open = [];
        let position = 0;
        let end = 0;
        let match;
        while ((match = tags.exec(html)) !== null) {
            const gap = html.slice(end, match.index);
            if (gap.includes('<')) {
                return [html];
            }
            end = tags.lastIndex;
            const tag = match[1]?.toLowerCase();
            if (rawTextTags.has(tag)) {
                return [html];
            }
            if (tag && match[0].startsWith('</')) {
                if (open.pop() !== tag) {
                    return [html];
                }
            } else if (tag && !emptyTags.has(tag)) {
                open.push(tag);
            }
            if (!open.length) {
                if (gap.trim() && position < match.index && position >= match.index - gap.length) {
                    parts.push(html.slice(position, match.index));
                    position = match.index;
                }
                parts.push(html.slice(position, end));
                position = end;
            }
        }
        if (open.length || html.slice(end).includes('<')) {
            return [html];
        }
        const tail = html.slice(position);
        if (tail.trim() || !parts.length) {
            parts.push(tail);
        } else {
            parts[parts.length - 1] += tail;
        }
        return parts;
    }

    function fragment(html) {
        const template = document.createElement('template');
        template.innerHTML = html;
        return template.content;
    }

    function attrs(node, allowed = []) {
        return [...node.attributes].every((attribute) => allowed.includes(attribute.name));
    }

    function onlyInline(node, safeUrl) {
        return [...node.childNodes].every((child) => child.nodeType === Node.TEXT_NODE || (inline.has(child.localName)
            && attrs(child, child.localName === 'a' ? ['href'] : [])
            && (child.localName !== 'a' || !child.hasAttribute('href') || safeUrl(child.getAttribute('href')))
            && onlyInline(child, safeUrl)));
    }

    function structuralChildren(node) {
        return [...node.childNodes].filter((child) => child.nodeType !== Node.TEXT_NODE || child.textContent.trim());
    }

    function detect(raw, safeUrl) {
        const block = {type: 'raw', raw};
        if (raw.length > 20000) {
            return block;
        }
        const nodes = structuralChildren(fragment(raw));
        if (nodes.length !== 1 || !nodes[0].localName) {
            return block;
        }
        const node = nodes[0];
        const type = node.localName;
        const kids = structuralChildren(node);
        if (type === 'p' && attrs(node) && kids.length === 1 && kids[0].localName === 'a'
            && kids[0].className === 'kkb-cta' && attrs(kids[0], ['class', 'href'])
            && !kids[0].children.length) {
            return {...block, type: 'button', text: kids[0].textContent, url: kids[0].getAttribute('href') || ''};
        }
        if (prose.has(type) && attrs(node) && onlyInline(node, safeUrl)) {
            return {...block, type, text: node.innerHTML};
        }
        if ((type === 'ol' || type === 'ul') && attrs(node) && kids.length && kids.length <= 60
            && kids.every((child) => child.localName === 'li' && attrs(child) && onlyInline(child, safeUrl))) {
            return {...block, type, items: kids.map((child) => child.innerHTML)};
        }
        const image = type === 'img' ? node : kids[0];
        const figure = type === 'figure' && attrs(node) && (kids.length === 1 || (kids.length === 2
            && kids[1].localName === 'figcaption' && attrs(kids[1]) && !kids[1].children.length));
        if ((type === 'img' || figure) && image?.localName === 'img' && attrs(image, ['src', 'alt', 'loading'])) {
            return {...block, type: 'image', url: image.getAttribute('src') || '', alt: image.getAttribute('alt') || '',
                caption: figure && kids[1] ? kids[1].textContent : ''};
        }
        if (type === 'hr' && attrs(node)) {
            return {...block, type};
        }
        if (type === 'pre' && attrs(node) && (node.children.length === 0 || (kids.length === 1
            && kids[0].localName === 'code' && attrs(kids[0]) && !kids[0].children.length))) {
            return {...block, type, text: node.textContent};
        }
        return block;
    }

    function blockHtml(block) {
        const type = block.type;
        if (type === 'raw') {
            return block.raw;
        }
        if (prose.has(type)) {
            return '<' + type + '>' + block.text + '</' + type + '>';
        }
        if (type === 'ol' || type === 'ul') {
            return '<' + type + '>' + block.items.map((item) => '<li>' + item + '</li>').join('') + '</' + type + '>';
        }
        if (type === 'image') {
            const image = '<img src="' + escape(block.url) + '" alt="' + escape(block.alt) + '" loading="lazy">';
            return block.caption ? '<figure>' + image + '<figcaption>' + escape(block.caption) + '</figcaption></figure>' : image;
        }
        if (type === 'button') {
            return '<p><a class="kkb-cta" href="' + escape(block.url) + '">' + escape(block.text) + '</a></p>';
        }
        if (type === 'pre') {
            return '<pre><code>' + escape(block.text) + '</code></pre>';
        }
        return '<hr>';
    }

    function createButton(label, action) {
        const button = element('button', 'kkb-button', label);
        button.type = 'button';
        button.addEventListener('click', action);
        return button;
    }

    function createField(title, node, value, update) {
        const label = element('label', 'kkb-field');
        label.append(element('span', '', title), node);
        node.value = value;
        node.addEventListener('input', () => update(node.value));
        return label;
    }

    function richField(html, label, update, safeUrl, announce) {
        const container = element('div', 'kkb-rich');
        const toolbox = element('div', 'kkb-rich-tools');
        const editor = element('div', 'kkb-rich-input');
        editor.setAttribute('contenteditable', 'true');
        editor.setAttribute('role', 'textbox');
        editor.setAttribute('aria-multiline', 'true');
        editor.setAttribute('aria-label', label);
        editor.append(fragment(html));
        let selected = null;
        const selection = () => window.getSelection();
        const saveRange = () => {
            const current = selection();
            if (current?.rangeCount && editor.contains(current.getRangeAt(0).commonAncestorContainer)) {
                selected = current.getRangeAt(0).cloneRange();
            }
        };
        const sync = () => {
            const copy = editor.cloneNode(true);
            for (const div of copy.querySelectorAll('div')) {
                div.before(document.createElement('br'));
                div.replaceWith(...div.childNodes);
            }
            update(onlyInline(copy, safeUrl) ? copy.innerHTML : escape(editor.innerText).replace(/\n/g, '<br>'));
        };
        editor.addEventListener('input', sync);
        editor.addEventListener('blur', saveRange);
        editor.addEventListener('keyup', saveRange);
        editor.addEventListener('pointerup', saveRange);
        editor.addEventListener('paste', (event) => {
            event.preventDefault();
            document.execCommand('insertText', false, event.clipboardData?.getData('text/plain') || '');
            sync();
        });
        editor.addEventListener('drop', (event) => event.preventDefault());
        const actions = [[$t('Bold'), 'bold'], [$t('Italic'), 'italic'], [$t('Link'), 'createLink'], [$t('Remove link'), 'unlink']];
        let urlBox;
        for (const [title, command] of actions) {
            const button = createButton(title, () => {
                saveRange();
                if (!selected || (selected.collapsed && command === 'createLink')) {
                    announce($t('Select text in this block first.'));
                    editor.focus();
                    return;
                }
                if (command === 'createLink') {
                    urlBox.hidden = false;
                    urlBox.querySelector('input').focus();
                } else {
                    format(command);
                }
            });
            button.addEventListener('mousedown', (event) => event.preventDefault());
            toolbox.append(button);
        }
        function format(command, value = null) {
            if (!selected || !editor.contains(selected.commonAncestorContainer)) {
                return;
            }
            editor.focus();
            selection().removeAllRanges();
            selection().addRange(selected);
            document.execCommand('styleWithCSS', false, false);
            document.execCommand(command, false, value);
            saveRange();
            sync();
        }
        const link = element('input');
        link.type = 'text';
        link.setAttribute('aria-label', $t('Link address'));
        link.placeholder = 'https://';
        urlBox = element('div', 'kkb-rich-url');
        urlBox.hidden = true;
        const insert = () => {
            const target = safeUrl(link.value);
            if (!target) {
                announce($t('Enter an HTTP or HTTPS address or a path beginning with /.'));
                link.focus();
                return;
            }
            urlBox.hidden = true;
            link.value = '';
            format('createLink', target);
        };
        link.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                insert();
            }
        });
        urlBox.append(link, createButton($t('Apply link'), insert), createButton($t('Cancel'), () => {
            urlBox.hidden = true;
            editor.focus();
        }));
        container.append(editor, toolbox, urlBox);
        return container;
    }

    function setupBuilder(form, source, safeUrl, requestImage) {
        const host = form.querySelector('[data-body-editor]');
        const tools = host.querySelector('[data-builder-tools]');
        const builder = host.querySelector('[data-builder]');
        const list = host.querySelector('[data-builder-list]');
        const outline = host.querySelector('[data-builder-outline]');
        const type = host.querySelector('[data-builder-type]');
        const add = host.querySelector('[data-builder-add]');
        const insertPosition = element('span', 'kkb-insert-position');
        add.after(insertPosition);
        const undo = host.querySelector('[data-builder-history="undo"]');
        const redo = host.querySelector('[data-builder-history="redo"]');
        const feedback = form.querySelector('[data-builder-feedback]');
        const labelOf = (value) => [...type.options].find((option) => option.value === value).textContent.trim();
        const announce = (message) => { feedback.textContent = message; };
        let blocks = [];
        let mode = 'blocks';
        let selected = null;
        let updating = false;
        let lastGroup = null;
        let lastEdit = 0;
        let history = [source.value];
        let cursor = 0;

        function controls() {
            undo.disabled = cursor === 0;
            redo.disabled = cursor === history.length - 1;
            insertPosition.textContent = selected === null ? $t('Insert at end')
                : $t('Insert after block %1').replace('%1', selected + 1);
        }

        function record(group = null) {
            if (source.value === history[cursor]) {
                return;
            }
            const now = Date.now();
            const merge = group && group === lastGroup && now - lastEdit < 850 && cursor > 0 && cursor === history.length - 1;
            if (merge) {
                history[cursor] = source.value;
            } else {
                history = history.slice(0, cursor + 1);
                history.push(source.value);
            }
            while (history.length > 30 || (history.length > 2 && history.reduce((size, value) => size + value.length, 0) > 4000000)) {
                history.shift();
            }
            cursor = history.length - 1;
            lastGroup = group;
            lastEdit = now;
            controls();
        }

        function changed(group = null) {
            record(group);
            updating = true;
            source.dispatchEvent(new Event('input', {bubbles: true}));
            updating = false;
        }

        function write(group = null) {
            source.value = blocks.map((block) => block.raw).join('');
            changed(group);
        }

        function read() {
            if (mode === 'blocks' && source.value.length > 2097152) {
                announce($t('Use HTML mode for large articles.'));
                mode = 'html';
            }
            const parts = mode === 'blocks' && source.value !== '' ? segments(source.value) : [];
            if (parts.length > maxBlocks) {
                announce($t('Use HTML mode for articles with more than 150 blocks.'));
                mode = 'html';
            }
            blocks = mode === 'blocks' ? parts.map((part) => detect(part, safeUrl)) : [];
            selected = null;
        }

        function renderOutline() {
            if (!outline.parentElement.open) {
                return;
            }
            const items = element('ol');
            blocks.forEach((block, index) => {
                if (!headings.has(block.type)) {
                    return;
                }
                const item = element('li', 'kkb-outline-' + block.type);
                const text = fragment(block.text).textContent.trim() || $t('Untitled heading');
                item.append(createButton(text, () => focusBlock(index)));
                items.append(item);
            });
            outline.replaceChildren(items.childElementCount ? items : element('p', '', $t('Add a heading to build the outline.')));
        }

        function patch(block, values, group = null) {
            if (!blocks.includes(block)) {
                return;
            }
            Object.assign(block, values);
            block.raw = blockHtml(block);
            write(group);
            if (headings.has(block.type)) {
                renderOutline();
            }
        }

        function focusBlock(index, action) {
            const row = list.children[index];
            const requested = action && row?.querySelector('[data-block-action="' + action + '"]:not(:disabled)');
            (requested || row?.querySelector('[contenteditable], input, textarea')
                || row?.querySelector('[data-block-action="select"]') || type).focus();
        }

        function select(index) {
            selected = index;
            [...list.children].forEach((row, position) => {
                row.classList.toggle('is-active', position === index);
                row.querySelector('[data-block-action="select"]').setAttribute('aria-pressed', String(position === index));
            });
            controls();
        }

        function move(index, offset, action) {
            const target = index + offset;
            if (target < 0 || target >= blocks.length) {
                return;
            }
            const [block] = blocks.splice(index, 1);
            blocks.splice(target, 0, block);
            selected = target;
            write();
            render();
            focusBlock(target, action);
            announce($t('Block moved to position %1.').replace('%1', target + 1));
        }

        function blockFields(body, block, label) {
            const input = (title, key, max) => {
                const control = element('input');
                control.type = 'text';
                control.maxLength = max;
                body.append(createField(title, control, block[key], (value) => patch(block, {[key]: value}, control)));
                return control;
            };
            if (prose.has(block.type)) {
                body.append(richField(block.text, label, (text) => patch(block, {text}, block), safeUrl, announce));
            } else if (block.type === 'ol' || block.type === 'ul') {
                const items = element(block.type, 'kkb-list-items');
                const renderItems = (focus = null) => {
                    items.replaceChildren();
                    block.items.forEach((value, index) => {
                        const item = element('li');
                        const editor = richField(value, $t('List item %1').replace('%1', index + 1), (text) => {
                            block.items[index] = text;
                            patch(block, {}, item);
                        }, safeUrl, announce);
                        const remove = createButton($t('Remove item %1').replace('%1', index + 1), () => {
                            block.items.splice(index, 1);
                            patch(block, {});
                            renderItems(Math.min(index, block.items.length - 1));
                            addItem.disabled = false;
                        });
                        remove.disabled = block.items.length === 1;
                        item.append(editor, remove);
                        items.append(item);
                    });
                    if (focus !== null) {
                        items.children[focus]?.querySelector('[contenteditable]').focus();
                    }
                };
                renderItems();
                const addItem = createButton($t('Add list item'), () => {
                    block.items.push('');
                    patch(block, {});
                    renderItems(block.items.length - 1);
                    addItem.disabled = block.items.length >= 60;
                });
                addItem.disabled = block.items.length >= 60;
                body.append(items, addItem);
            } else if (block.type === 'image') {
                const url = input($t('Image URL'), 'url', 2048);
                const alt = input($t('Alternative text'), 'alt', 255);
                alt.parentElement.append(element('small', '', $t('Describe the image for readers who cannot see it. Leave blank for a decorative image.')));
                input($t('Caption'), 'caption', 500);
                const upload = element('input');
                upload.type = 'file';
                upload.accept = 'image/jpeg,image/png,image/gif,image/webp';
                const uploadLabel = element('label', 'kkb-upload', $t('Upload image'));
                uploadLabel.append(upload);
                const photo = element('img', 'kkb-block-image');
                photo.loading = 'lazy';
                photo.referrerPolicy = 'no-referrer';
                photo.alt = '';
                photo.hidden = true;
                const preview = createButton($t('Show image preview'), () => {
                    const src = safeUrl(url.value, false);
                    if (!src) {
                        announce($t('Enter an image address or upload an image.'));
                        url.focus();
                        return;
                    }
                    photo.hidden = !photo.hidden;
                    photo.alt = alt.value;
                    photo.src = src;
                    preview.textContent = photo.hidden ? $t('Show image preview') : $t('Hide image preview');
                    preview.setAttribute('aria-expanded', String(!photo.hidden));
                });
                preview.setAttribute('aria-expanded', 'false');
                url.addEventListener('input', () => {
                    photo.hidden = true;
                    photo.removeAttribute('src');
                    preview.textContent = $t('Show image preview');
                    preview.setAttribute('aria-expanded', 'false');
                });
                body.append(uploadLabel, preview, photo);
                upload.addEventListener('change', async () => {
                    const file = upload.files[0];
                    upload.value = '';
                    if (!file) {
                        return;
                    }
                    upload.disabled = true;
                    const result = await requestImage(file, feedback);
                    upload.disabled = false;
                    if (result?.url && safeUrl(result.url, false)) {
                        patch(block, {url: result.url});
                        url.value = result.url;
                        if (!photo.hidden) {
                            photo.src = result.url;
                        }
                        alt.focus();
                    }
                });
            } else if (block.type === 'button') {
                input($t('Button label'), 'text', 255);
                input($t('Destination URL'), 'url', 2048);
            } else if (block.type === 'raw' || block.type === 'pre') {
                const code = element('textarea', 'kkb-block-code');
                code.rows = 4;
                code.spellcheck = false;
                const key = block.type === 'raw' ? 'raw' : 'text';
                body.append(createField(block.type === 'raw' ? $t('HTML source') : $t('Code'), code, block[key], (value) => {
                    patch(block, {[key]: value}, code);
                }));
                if (block.type === 'raw') {
                    body.append(element('small', '', $t('This block keeps its original HTML. Edit the source above.')));
                }
            } else {
                body.append(element('hr'));
            }
        }

        function render() {
            source.hidden = mode === 'blocks';
            builder.hidden = mode !== 'blocks';
            for (const button of tools.querySelectorAll('[data-builder-mode]')) {
                button.setAttribute('aria-pressed', String(button.dataset.builderMode === mode));
            }
            list.replaceChildren();
            add.disabled = blocks.length >= maxBlocks;
            controls();
            if (mode !== 'blocks') {
                return;
            }
            if (!blocks.length) {
                list.append(element('li', 'kkb-block-empty', $t('Choose a block to start writing.')));
                renderOutline();
                return;
            }
            blocks.forEach((block, index) => {
                const label = labelOf(block.type);
                const name = $t('%1, block %2').replace('%1', label).replace('%2', index + 1);
                const row = element('li', 'kkb-block');
                row.classList.toggle('is-active', selected === index);
                const header = element('div', 'kkb-block-header');
                const choose = createButton(label, () => select(selected === index ? null : index));
                choose.className = 'kkb-block-type';
                choose.dataset.blockAction = 'select';
                choose.setAttribute('aria-label', name);
                choose.setAttribute('aria-pressed', String(selected === index));
                const actions = element('div', 'kkb-block-actions');
                const specs = [
                    ['up', $t('Move up'), index === 0, () => move(index, -1, 'up')],
                    ['down', $t('Move down'), index === blocks.length - 1, () => move(index, 1, 'down')],
                    ['duplicate', $t('Duplicate'), blocks.length >= maxBlocks, () => {
                        blocks.splice(index + 1, 0, {...block, items: block.items?.slice()});
                        selected = index + 1;
                        write();
                        render();
                        focusBlock(selected);
                        announce($t('%1 added.').replace('%1', label));
                    }],
                    ['remove', $t('Remove'), false, () => {
                        blocks.splice(index, 1);
                        selected = null;
                        write();
                        render();
                        focusBlock(Math.min(index, blocks.length - 1), 'select');
                        announce($t('Block removed. Undo to bring it back.'));
                    }],
                ];
                for (const [key, title, disabled, action] of specs) {
                    const control = createButton(title, action);
                    control.dataset.blockAction = key;
                    control.disabled = disabled;
                    control.setAttribute('aria-label', title + ' · ' + name);
                    actions.append(control);
                }
                const body = element('div', 'kkb-block-fields');
                blockFields(body, block, name);
                body.addEventListener('focusin', () => select(index));
                header.append(choose, actions);
                row.append(header, body);
                list.append(row);
            });
            renderOutline();
        }

        function replace(html) {
            source.value = html;
            read();
            changed();
            render();
        }

        function insertBlocks(entries) {
            if (mode === 'html') {
                replace(source.value + entries.map((entry) => '\n' + blockHtml(entry)).join(''));
                source.focus();
                return true;
            }
            if (blocks.length + entries.length > maxBlocks) {
                announce($t('Switch to HTML to add more blocks.'));
                return false;
            }
            const index = selected === null ? blocks.length : selected + 1;
            for (const entry of entries) {
                entry.raw = blockHtml(entry);
            }
            blocks.splice(index, 0, ...entries);
            selected = index;
            write();
            render();
            focusBlock(index);
            return true;
        }

        tools.hidden = false;
        tools.addEventListener('click', (event) => {
            const next = event.target.dataset.builderMode;
            if (!next || next === mode) {
                return;
            }
            mode = next;
            lastGroup = null;
            announce('');
            read();
            render();
            mode === 'html' ? source.focus() : focusBlock(0);
        });
        function travel(offset) {
            const target = cursor + offset;
            if (target < 0 || target >= history.length) {
                return;
            }
            cursor = target;
            lastGroup = null;
            source.value = history[cursor];
            read();
            changed();
            render();
        }
        undo.addEventListener('click', () => travel(-1));
        redo.addEventListener('click', () => travel(1));
        source.addEventListener('input', () => {
            if (!updating) {
                record(source);
            }
        });
        outline.parentElement.addEventListener('toggle', renderOutline);
        add.addEventListener('click', () => {
            const entry = {type: type.value, raw: '<div></div>', text: '', url: '', alt: '', caption: '', items: ['']};
            if (insertBlocks([entry])) {
                announce($t('%1 added.').replace('%1', labelOf(entry.type)));
            }
        });
        read();
        render();
        return {
            restore: () => replace(source.value),
            insertBlocks,
            validate: () => {
                const invalid = blocks.findIndex((block) => (block.type === 'image' && !safeUrl(block.url, false))
                    || (block.type === 'button' && (!safeUrl(block.url) || !block.text.trim())));
                if (invalid < 0) {
                    return true;
                }
                focusBlock(invalid);
                announce(blocks[invalid].type === 'image' ? $t('Enter an image address or upload an image.')
                    : $t('Enter a destination and label for the button link.'));
                return false;
            }
        };
    }

    function writingTools(form, source, field, builder, cleanedMarkup, uploadCover) {
        const tools = form.querySelector('[data-writing-tools]');
        const panel = tools.querySelector('[data-writing-suggestion]');
        const output = panel.querySelector('[data-writing-output]');
        const apply = panel.querySelector('[data-writing-apply]');
        const status = tools.querySelector('[data-writing-status]');
        const request = tools.querySelector('[data-writing-request]');
        const input = tools.querySelector('[data-writing-input]');
        const task = tools.querySelector('[data-writing-task]');
        const coverPanel = tools.querySelector('[data-writing-cover]');
        const coverCanvas = coverPanel?.querySelector('canvas');
        const coverApply = coverPanel?.querySelector('[data-writing-cover-apply]');
        const coverClose = coverPanel?.querySelector('[data-writing-cover-close]');
        const coverCost = tools.querySelector('[data-writing-cover-cost]');
        const targetFields = {title: 'title', excerpt: 'excerpt', description: 'meta_description'};
        const extensions = {'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp'};
        const maxCoverBase64Length = 4 * Math.ceil(4 * 1024 * 1024 / 3);
        let action = '';
        let trigger = null;
        let pending = false;
        let suggestedCover = null;

        function text() {
            const body = cleanedMarkup(source.value).content;
            const walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT);
            const pieces = [];
            let node;
            while ((node = walker.nextNode())) {
                if (node.textContent.trim()) {
                    pieces.push(node.textContent);
                }
            }
            return pieces.join(' ').replace(/\s+/gu, ' ').trim();
        }

        function show(next, value, button) {
            clearCover();
            action = next;
            trigger = button;
            output.value = value;
            output.maxLength = {title: 255, description: 160, excerpt: 320}[next] ?? 8000;
            const labels = {title: $t('Use as title'), excerpt: $t('Use as excerpt'), description: $t('Use as search description'),
                outline: $t('Insert outline headings'), rewrite: $t('Insert as paragraphs')};
            apply.textContent = labels[next] || '';
            apply.hidden = next === 'review';
            apply.disabled = !value.trim();
            panel.hidden = false;
            status.textContent = $t('Suggestion ready for review.');
            output.focus();
        }

        function clearCover() {
            if (coverPanel) {
                coverPanel.hidden = true;
                coverCanvas.width = 0;
                coverCanvas.height = 0;
                suggestedCover = null;
            }
        }

        async function showCover(cover) {
            if (!coverPanel || !Object.hasOwn(extensions, cover.mime) || typeof cover.base64 !== 'string'
                || !cover.base64 || cover.base64.length > maxCoverBase64Length) {
                throw new Error('Invalid cover image');
            }
            const bytes = Uint8Array.from(atob(cover.base64), (byte) => byte.charCodeAt(0));
            const file = new File([bytes], 'article-cover.' + extensions[cover.mime], {type: cover.mime});
            const bitmap = await createImageBitmap(file);
            try {
                const scale = Math.min(1, 640 / Math.max(bitmap.width, bitmap.height));
                coverCanvas.width = Math.max(1, Math.round(bitmap.width * scale));
                coverCanvas.height = Math.max(1, Math.round(bitmap.height * scale));
                coverCanvas.getContext('2d').drawImage(bitmap, 0, 0, coverCanvas.width, coverCanvas.height);
            } finally {
                bitmap.close();
            }
            suggestedCover = file;
            trigger = request;
            coverPanel.hidden = false;
            status.textContent = $t('Cover image ready for review.');
            coverApply.focus();
        }

        function close(message, restoreFocus = true) {
            panel.hidden = true;
            output.value = '';
            clearCover();
            status.textContent = message;
            if (restoreFocus) {
                trigger?.focus();
            }
        }

        function local(next, button) {
            const value = next === 'outline' ? $t('Introduction\nMain points\nNext steps') : text();
            if (!value) {
                status.textContent = $t('Write an article paragraph first.');
                return;
            }
            const limit = next === 'description' ? 160 : 320;
            const end = [...value].slice(0, limit - 1).join('');
            const excerpt = [...value].length > limit ? (end.replace(/\s+\S*$/u, '') || end) + '…' : value;
            show(next, excerpt, button);
        }

        tools.hidden = false;
        const localButtons = [...tools.querySelectorAll('[data-writing-local]')];
        for (const button of localButtons) {
            button.addEventListener('click', () => local(button.dataset.writingLocal, button));
        }
        panel.querySelector('[data-writing-close]').addEventListener('click', () => close($t('Suggestion closed.')));
        output.addEventListener('input', () => { apply.disabled = !output.value.trim(); });
        apply.addEventListener('click', () => {
            const value = (action === 'title' ? output.value.replace(/\s+/gu, ' ') : output.value).trim();
            if (!value || action === 'review') {
                return;
            }
            const target = targetFields[action];
            if (target) {
                const control = field(target);
                const label = {title: $t('title'), excerpt: $t('excerpt'), description: $t('search description')}[action];
                if (control.value.trim() && control.value.trim() !== value
                    && !window.confirm($t('Replace the current %1 with this suggestion?').replace('%1', label))) {
                    return;
                }
                control.value = value;
                control.dispatchEvent(new Event('input', {bubbles: true}));
            } else {
                const type = action === 'outline' ? 'h2' : 'p';
                const lines = value.split(action === 'outline' ? /\n+/ : /\n\s*\n/);
                const blocks = lines.map((line) => line.trim()).filter(Boolean)
                    .map((line) => ({type, text: escape(line).replace(/\n/g, '<br>')}));
                if (builder.insertBlocks(blocks) === false) {
                    status.textContent = $t('Switch to HTML to add more blocks.');
                    return;
                }
            }
            close($t('Suggestion applied to your unsaved edits.'), Boolean(target));
        });
        if (!request) {
            return;
        }
        function setPending(value) {
            pending = value;
            request.disabled = value;
            localButtons.forEach((button) => { button.disabled = value; });
        }
        if (coverPanel) {
            const textRequestLabel = request.textContent;
            function updateCoverControls() {
                const coverSelected = task.value === 'cover';
                coverCost.hidden = !coverSelected;
                request.textContent = coverSelected ? $t('Send text to generate a cover preview') : textRequestLabel;
                if (coverSelected) {
                    request.setAttribute('aria-describedby', coverCost.id);
                } else {
                    request.removeAttribute('aria-describedby');
                }
            }
            task.addEventListener('change', updateCoverControls);
            updateCoverControls();
            coverClose.addEventListener('click', () => close($t('Cover preview closed.')));
            coverApply.addEventListener('click', async () => {
                if (!suggestedCover || pending) {
                    return;
                }
                if (field('image').value.trim() && !window.confirm($t('Replace the current cover image?'))) {
                    return;
                }
                setPending(true);
                coverApply.disabled = true;
                coverClose.disabled = true;
                let applied = false;
                try {
                    applied = await uploadCover(suggestedCover, status);
                } finally {
                    setPending(false);
                    coverApply.disabled = false;
                    coverClose.disabled = false;
                }
                if (applied) {
                    close($t('Cover image uploaded. Review its alternative text and save the article to keep this change.'));
                } else {
                    coverApply.focus();
                }
            });
        }
        tools.querySelector('[data-writing-copy]').addEventListener('click', () => {
            const article = [field('title').value.trim(), text()].filter(Boolean).join('\n\n');
            input.value = article.slice(0, input.maxLength).replace(/[\uD800-\uDBFF]$/, '');
            input.focus();
        });
        request.addEventListener('click', async () => {
            if (pending) {
                return;
            }
            const shared = input.value.trim();
            if (!shared) {
                status.textContent = $t('Enter some text to request a suggestion.');
                input.focus();
                return;
            }
            const next = task.value;
            setPending(true);
            panel.hidden = true;
            clearCover();
            status.textContent = next === 'cover' ? $t('Generating a cover preview…') : $t('Waiting for the writing provider…');
            const data = new FormData();
            data.append('form_key', form.elements.form_key.value);
            data.append('task', next);
            data.append('provider', tools.dataset.assistProvider);
            data.append('text', shared);
            try {
                const response = await fetch(tools.dataset.assistUrl, {method: 'POST', credentials: 'same-origin',
                    headers: {'X-Requested-With': 'XMLHttpRequest'}, body: data});
                const result = await response.json();
                if (response.ok && next === 'cover' && result.cover) {
                    await showCover(result.cover);
                } else if (response.ok && next !== 'cover' && typeof result.suggestion === 'string') {
                    show(next, result.suggestion, request);
                } else {
                    status.textContent = typeof result.message === 'string' ? result.message : $t('The provider could not complete the request.');
                }
            } catch {
                status.textContent = $t('The writing assistant could not complete the request. Try again.');
            } finally {
                setPending(false);
            }
        });
    }

    return function (form, source, field, safeUrl, cleanedMarkup, requestImage, uploadCover) {
        const builder = setupBuilder(form, source, safeUrl, requestImage);
        writingTools(form, source, field, builder, cleanedMarkup, uploadCover);
        return builder;
    };
});

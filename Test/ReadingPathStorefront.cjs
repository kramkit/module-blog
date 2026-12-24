/* Run: node ReadingPathStorefront.cjs <cms-url> [cms-url ...] */
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const urls = process.argv.slice(2);
assert.ok(urls.length, 'Provide at least one CMS page URL');

async function run(browser, url, width, storage = 'normal') {
    const mobile = width !== 1366;
    const context = await browser.newContext({
        viewport: { width, height: mobile ? 844 : 850 },
        isMobile: mobile,
        hasTouch: mobile
    });
    try {
        if (storage !== 'normal') {
            await context.addInitScript(mode => {
                for (const method of ['getItem', 'setItem', 'removeItem']) {
                    const original = Storage.prototype[method];
                    Storage.prototype[method] = function (key, ...args) {
                        if (String(key).startsWith('kramkit-blog:steps:') &&
                            (mode === 'unavailable' || (this === localStorage && method === 'setItem'))) {
                            throw new DOMException('Storage unavailable', 'QuotaExceededError');
                        }
                        return original.call(this, key, ...args);
                    };
                }
            }, storage);
        }
        const page = await context.newPage();
        await page.goto(url, { waitUntil: 'domcontentloaded' });
        const path = page.locator('[data-kk-path]');
        await path.first().waitFor();
        assert.equal(await path.count(), 1, 'Expected one reading path');
        const boxes = path.locator('input[data-step]');
        const labels = path.locator('.kkb-step-toggle');
        const details = await boxes.evaluateAll(els => els.map(el => ({ id: el.dataset.step, minutes: Number(el.dataset.minutes) })));
        assert.ok(details.length >= 3, 'Expected at least three guest steps');
        assert.equal(new Set(details.map(step => step.id)).size, details.length, 'Step IDs must be unique');
        const ids = details.map(step => step.id);
        async function verify(marked) {
            assert.deepEqual(await boxes.evaluateAll(els => els.map(el => el.dataset.step)), ids, 'Step IDs and order');
            for (let i = 0; i < ids.length; i++) assert.equal(await boxes.nth(i).isChecked(), marked.includes(i), `Step ${ids[i]}`);
            const progress = path.locator('progress');
            assert.ok(await progress.isVisible(), 'Progress must be visible');
            assert.equal(await progress.evaluate(el => el.value), marked.length);
            assert.equal(await progress.evaluate(el => el.max), ids.length);
            const minutes = details.reduce((sum, step, i) => sum + (marked.includes(i) ? 0 : step.minutes), 0);
            const text = marked.length === ids.length ? await path.getAttribute('data-complete') :
                (await path.getAttribute('data-remaining')).replace('%1', String(marked.length)).replace('%2', String(ids.length)).replace('%3', String(minutes));
            assert.equal(await path.locator('[data-path-status]').innerText(), text);
        }
        async function toggle(i) {
            if (mobile) await labels.nth(i).tap();
            else await boxes.nth(i).click();
        }
        async function reload() {
            await page.reload({ waitUntil: 'domcontentloaded' });
            await path.waitFor();
        }
        await verify([]);
        const notice = path.locator('[data-path-notice]');
        if (storage === 'normal') assert.equal((await notice.innerText()).trim(), '', 'Normal storage notice must be empty');
        const middle = Math.floor(ids.length / 2);
        await toggle(middle);
        await verify([middle]);
        if (storage !== 'normal') {
            assert.ok(await notice.isVisible(), 'Storage warning must be visible');
            assert.equal((await notice.innerText()).trim(), await notice.getAttribute(storage === 'quota' ? 'data-tab' : 'data-page'));
            if (storage === 'quota') {
                await reload();
                await verify([middle]);
                assert.ok(await notice.isVisible(), 'Tab-only notice must remain visible after reload');
                await toggle(middle);
                await reload();
                await verify([]);
            } else {
                await reload();
                await verify([]);
                assert.ok(await notice.isVisible(), 'Reload warning must remain visible');
            }
            return;
        }
        await reload();
        await verify([middle]);
        const link = path.locator('.kkb-step-info a').first();
        const href = await link.getAttribute('href');
        assert.ok(href, 'Article link must have a destination');
        const title = (await link.innerText()).trim();
        const destination = new URL(href, page.url()).href;
        const [response] = await Promise.all([
            page.waitForResponse(response => response.url() === destination && response.request().isNavigationRequest()),
            mobile ? link.tap() : link.click()
        ]);
        assert.ok(response.ok(), `Article response: ${response.status()}`);
        await page.waitForURL(destination, { waitUntil: 'domcontentloaded' });
        assert.ok((await page.locator('h1').first().innerText()).includes(title), 'Article title must appear on destination');
        await page.goBack({ waitUntil: 'domcontentloaded' });
        await path.waitFor();
        await verify([middle]);
        for (let i = 0; i < ids.length; i++) if (i !== middle) await toggle(i);
        await reload();
        await verify(ids.map((_, i) => i));
        await toggle(middle);
        const others = ids.map((_, i) => i).filter(i => i !== middle);
        await reload();
        await verify(others);
        for (const i of others) await toggle(i);
        await verify([]);
        if (!mobile) {
            await boxes.first().focus();
            await page.keyboard.press('Space');
            await verify([0]);
            await page.keyboard.press('Space');
            await verify([]);
        }
        const overflow = await path.evaluate(root => {
            const viewport = document.documentElement.clientWidth;
            const items = [...root.querySelectorAll('.kkb-step-info a, .kkb-step-toggle')];
            return document.documentElement.scrollWidth > viewport + 1 || items.some(el => {
                const rect = el.getBoundingClientRect();
                return rect.left < -1 || rect.right > viewport + 1 || el.scrollWidth > el.clientWidth + 1;
            });
        });
        assert.equal(overflow, false, 'Reading path labels or links overflow');
        await reload();
        await verify([]);
    } finally {
        await context.close();
    }
}

(async () => {
    const browser = await chromium.launch({ headless: true, ...(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {}) });
    try {
        for (const url of urls) {
            for (const width of [1366, 390, 320]) {
                await run(browser, url, width);
                console.log(`PASS ${new URL(url).origin}${new URL(url).pathname} ${width}px`);
            }
            for (const storage of ['quota', 'unavailable']) {
                await run(browser, url, 390, storage);
                console.log(`PASS ${new URL(url).origin}${new URL(url).pathname} ${storage}`);
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });

/* Run: node WidgetStorefront.cjs <cms-url> [cms-url ...]
 * Fixture: three visible and one restricted reading-path article, two identical
 * headline widgets, and populated hero, author, categories, series, archive,
 * topics, feed, curated, search and single-product shop widgets.
 */
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const urls = process.argv.slice(2);
assert.ok(urls.length, 'Provide at least one CMS page URL');

async function run(browser, url, width) {
    const origin = new URL(url).origin;
    const context = await browser.newContext({ viewport: { width, height: width === 390 ? 844 : 850 } });
    const errors = [];
    const requests = [];
    try {
        await context.route('**/*', route => {
            const target = new URL(route.request().url());
            return target.origin === origin ? route.continue() : route.abort();
        });
        const page = await context.newPage();
        page.on('request', request => requests.push(request.url()));
        page.on('pageerror', error => errors.push(`JavaScript: ${error.message}`));
        page.on('response', response => {
            if (response.status() >= 400) errors.push(`HTTP ${response.status()}: ${response.url()}`);
        });
        await page.goto(url, { waitUntil: 'domcontentloaded' });
        const path = page.locator('[data-kk-path]');
        await path.waitFor();
        const headlines = page.locator('.kkb-widget--headlines');
        await headlines.last().waitFor();
        assert.equal(await headlines.count(), 2, 'Expected two headlines widgets');
        const headlineUrls = await headlines.evaluateAll(els => els.map(el => new URL(el.parentElement.dataset.kkblogSelection, document.baseURI).href));
        assert.equal(headlineUrls[0], headlineUrls[1], 'Headline endpoints must match');
        const requestsForWidgets = requests.map(request => new URL(request)).filter(url =>
            url.pathname === new URL(headlineUrls[0]).pathname);
        const headlinesRequested = requestsForWidgets.flatMap(url => url.searchParams.has('batch')
            ? JSON.parse(url.searchParams.get('batch')) : [Object.fromEntries(url.searchParams)])
            .filter(params => params.widget === 'headlines');
        assert.equal(headlinesRequested.length, 1, 'Identical headlines must share one response');
        assert.equal(requestsForWidgets.length, 1, 'One request per widget group');
        assert.ok(requestsForWidgets[0].searchParams.has('batch') && requestsForWidgets[0].searchParams.has('path_ids'),
            'Group same-store widgets and reading path');
        const pathUrl = await path.evaluate(el => el.parentElement.dataset.kkblogSelection);
        assert.ok(pathUrl && !requests.includes(pathUrl), 'No redundant reading path request');
        for (const name of ['hero', 'author', 'categories', 'series', 'archive', 'topics', 'feed', 'curated', 'search', 'shop']) {
            const widget = page.locator(`.kkb-widget--${name}`);
            await widget.waitFor();
            assert.equal(await widget.count(), 1, `Expected one ${name} widget`);
        }
        assert.equal(await path.count(), 1, 'Expected one reading path');
        const boxes = path.locator('input[data-step]');
        assert.equal(await boxes.count(), 3, 'Only the three visible path articles must render');
        await boxes.first().focus();
        await page.keyboard.press('Space');
        assert.ok(await boxes.first().isChecked(), 'Keyboard toggles path progress');
        await page.reload({ waitUntil: 'domcontentloaded' });
        await path.waitFor();
        assert.ok(await boxes.first().isChecked(), 'Progress survives reload');
        const product = page.locator('.kkb-widget--shop .kkb-widget-product-image');
        await product.waitFor();
        assert.equal(await product.count(), 1, 'Expected one shop product');
        const productWidth = await product.evaluate(el => el.getBoundingClientRect().width);
        assert.ok(productWidth > 0 && productWidth <= 320.5, `Product image width: ${productWidth}`);
        const dimensions = await page.evaluate(() => ({ viewport: document.documentElement.clientWidth, page: document.documentElement.scrollWidth }));
        assert.ok(dimensions.page <= dimensions.viewport + 1, `Page overflows: ${JSON.stringify(dimensions)}`);
        const hero = page.locator('.kkb-widget--hero a').first();
        await hero.waitFor();
        const destination = new URL(await hero.getAttribute('href'), page.url()).href;
        await hero.focus();
        await Promise.all([page.waitForURL(destination, { waitUntil: 'domcontentloaded' }), page.keyboard.press('Enter')]);
        assert.ok(await page.locator('h1').first().isVisible(), 'Article heading is visible');
        await page.goBack({ waitUntil: 'domcontentloaded' });
        const search = page.locator('.kkb-widget--search input');
        await search.waitFor();
        await search.fill('trail');
        await Promise.all([page.waitForURL(u => u.searchParams.get('q') === 'trail', { waitUntil: 'domcontentloaded' }), search.press('Enter')]);
        const searchUrl = page.url();
        await page.waitForTimeout(3000);
        assert.equal(page.url(), searchUrl, 'Search URL must remain stable');
        assert.deepEqual(errors, [], 'No JavaScript or HTTP errors');
    } finally {
        await context.close();
    }
}

(async () => {
    const browser = await chromium.launch({ headless: true, ...(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {}) });
    try {
        for (const url of urls) for (const width of [390, 1366]) {
            await run(browser, url, width);
            console.log(`PASS ${new URL(url).origin}${new URL(url).pathname} ${width}px`);
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });

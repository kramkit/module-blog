/* Run against a disposable loopback store. See docs/Performance.md for the fixture format. */
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const { createHash } = require('node:crypto');
const { performance } = require('node:perf_hooks');

const [, , mode, file, count = '20'] = process.argv;
assert.ok(mode === '--local' && file, 'Use --local FIXTURE.json [ROUNDS]');
const rounds = Number(count);
assert.ok(Number.isInteger(rounds) && rounds >= 1 && rounds <= 100, 'Use 1 to 100 rounds');
const data = JSON.parse(fs.readFileSync(file, 'utf8'));
const labels = Object.keys(data.stores);
assert.ok(labels.length && labels.length <= 4 && labels.every(name => /^[\p{L}0-9_-]+$/u.test(name)), 'Invalid store names');
assert.ok([data.root, data.article, data.category].every(value => typeof value === 'string' && /^[a-z0-9-]+$/.test(value)));
assert.ok(data.ids.length <= 12 && data.ids.length > 0 && data.visible.length > 0);
for (const list of [data.ids, data.visible]) {
    assert.ok(Array.isArray(list) && list.every(id => Number.isSafeInteger(id) && id > 0));
    assert.equal(new Set(list).size, list.length);
}
assert.deepEqual(data.ids.filter(id => data.visible.includes(id)), data.visible);
assert.ok([data.sku, data.query].every(value => typeof value === 'string' && value.trim()));
const strip = 'kkblog/index/strip/?';
const routes = {
    article: data.root + '/' + data.article,
    category: data.root + '/category/' + data.category,
    path: strip + new URLSearchParams({ selection: 'path', article_ids: data.ids.join(',') }),
    latest: strip + 'selection=latest&limit=6',
    product: strip + new URLSearchParams({ sku: data.sku, limit: 6 }),
    search: strip + new URLSearchParams({ q: data.query, limit: 6 }),
    control: 'customer/account/login/'
};
const cases = labels.flatMap(label => {
    const base = new URL(data.stores[label]);
    assert.ok(base.protocol === 'http:' && !base.username && !base.password && !base.search && !base.hash);
    assert.ok(base.pathname.endsWith('/'), 'Include the trailing slash on the base URL');
    return Object.entries(routes).map(([route, path]) => ({ label, route, base, url: new URL(path, base) }));
});

function measure({ label, route, base, url }, round) {
    return new Promise((resolve, reject) => {
        const start = performance.now();
        // Keep the virtual host and connect exclusively to this machine. Do not follow redirects or send cookies.
        const req = http.get({
            hostname: '127.0.0.1', port: url.port || 80, path: url.pathname + url.search,
            agent: false, headers: { Host: url.host, Accept: 'text/html' }
        }, res => {
            const first = performance.now() - start;
            const chunks = [];
            res.on('data', chunk => chunks.push(chunk));
            res.on('error', reject);
            res.on('end', () => {
                const elapsed = performance.now() - start;
                try {
                    const bytes = Buffer.concat(chunks);
                    const html = bytes.toString('utf8');
                    assert.equal(res.statusCode, 200, label + ' ' + route);
                    if (route === 'control') {
                        assert.match(html, /customer-account-login|login-form|customer-login/);
                    } else {
                        const cache = res.headers['cache-control'] || '';
                        assert.match(cache, /\bprivate\b/);
                        assert.match(cache, /\bno-store\b/);
                        if (route === 'article' || route === 'category') {
                            assert.ok(html.includes('data-kk-blog') && html.includes(url.href));
                        } else {
                            assert.equal(res.headers['x-kramkit-content'], 'articles');
                            assert.ok(!(res.headers['set-cookie'] || []).some(v => /^X-Magento-Vary=/i.test(v)));
                            assert.ok(html.includes('kkb-strip') && html.includes(base.href + data.root + '/'));
                            if (route === 'path') {
                                const ids = [...html.matchAll(/data-step="(\d+)-/g)].map(m => Number(m[1]));
                                assert.deepEqual(ids, data.visible);
                            } else {
                                assert.equal((html.match(/<article class="kkb-card"/g) || []).length, 6);
                            }
                        }
                    }
                    const digest = createHash('sha256').update(bytes).digest('hex');
                    resolve([round, label, route, first.toFixed(3), elapsed.toFixed(3), bytes.length, digest].join(','));
                } catch (error) {
                    reject(error);
                }
            });
        });
        req.setTimeout(30000, () => req.destroy(new Error('Local request timed out')));
        req.on('error', reject);
    });
}

async function run() {
    // Deterministic shuffle so that separate installations can replay the request order.
    let seed = 8917;
    console.log('round,theme,route,ttfb_ms,elapsed_ms,bytes,sha256');
    for (let round = -2; round < rounds; ++round) {
        for (let i = cases.length - 1; i > 0; --i) {
            seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
            const j = seed % (i + 1);
            [cases[i], cases[j]] = [cases[j], cases[i]];
        }
        for (let i = 0; i < cases.length; i += 3) {
            const rows = await Promise.all(cases.slice(i, i + 3).map(item => measure(item, round)));
            if (round >= 0) rows.forEach(row => console.log(row));
        }
    }
}

run().catch(error => {
    console.error(error);
    process.exitCode = 1;
});

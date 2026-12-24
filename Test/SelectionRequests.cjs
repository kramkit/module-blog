/* Exercise the storefront request scheduler without a browser or network connection. */
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const script = new vm.Script(fs.readFileSync(path.join(__dirname, '../view/frontend/web/js/selection.js'), 'utf8'));
const origin = 'https://store.test';
const endpoint = origin + '/one/kkblog/index/widget/';
const strip = origin + '/one/kkblog/index/strip/?selection=path&article_ids=7%2C5&title=Field+notes';
const reading = { kkblogSelection: strip, pathBatch: endpoint };
const hero = { kkblogSelection: endpoint + '?widget=hero', widgetStyles: 'widgets.css' };

async function requests(data, mode) {
    const sent = [];
    const slots = data.map(dataset => ({ dataset: { ...dataset } }));
    script.runInNewContext({
        URL, location: { origin }, document: { baseURI: origin, querySelectorAll: () => slots },
        fetch: async (target, options) => {
            sent.push(target.href);
            assert.equal(options.credentials, 'same-origin');
            assert.equal(options.redirect, 'error');
            if (!target.searchParams.has('batch')) {
                return { ok: true, headers: { get: () => 'articles' }, text: async () => '' };
            }
            if (mode === 'offline') throw new Error('Request failed');
            if (mode === 'long') return { status: 414, ok: false };
            if (mode === 'error') return { status: 500, ok: false };
            const list = JSON.parse(target.searchParams.get('batch')).map(() => '');
            if (mode !== 'previous' && target.searchParams.has('path_ids')) list.push('');
            return { ok: true, headers: { get: () => 'widgets' }, json: async () => list };
        }
    });
    await new Promise(resolve => setImmediate(resolve));
    return sent;
}

(async () => {
    const combined = await requests([reading, hero, reading, hero]);
    assert.equal(combined.length, 1);
    const params = new URL(combined[0]).searchParams;
    assert.equal(params.get('path_ids'), '7,5');
    assert.equal(params.get('path_title'), 'Field notes');
    assert.deepEqual(JSON.parse(params.get('batch')), [{ widget: 'hero' }]);
    assert.deepEqual(await requests([reading]), [strip]);
    for (const mode of ['previous', 'error', 'offline']) {
        assert.deepEqual(await requests([reading, hero], mode), [combined[0], strip]);
    }
    assert.deepEqual(await requests([reading, hero], 'long'), [combined[0], hero.kkblogSelection, strip]);
    for (const extra of ['?___store=two', '?currency=USD']) {
        const other = { ...reading, pathBatch: endpoint + extra };
        assert.deepEqual(await requests([other, hero]), [strip, hero.kkblogSelection]);
    }
    const second = { ...reading, kkblogSelection: strip.replace('7%2C5', '3%2C4') };
    assert.deepEqual(await requests([reading, hero, second]), [second.kkblogSelection, combined[0]]);
    const large = { ...reading, kkblogSelection: strip + '%20'.repeat(1200) + '%C3%A9'.repeat(500) };
    assert.deepEqual(await requests([large, hero]), [large.kkblogSelection, hero.kkblogSelection]);
    const foreign = { ...reading, kkblogSelection: strip.replace(origin, 'https://other.test') };
    assert.deepEqual(await requests([foreign, hero]), [hero.kkblogSelection]);
    console.log('Selection grouping, isolation and fallback checks passed.');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});

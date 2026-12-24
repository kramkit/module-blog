/* Run from the Magento development root with Page Builder installed. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = path.resolve(__dirname, '../view/adminhtml/web/js/pagebuilder');

function amd(filename, ...dependencies) {
    let exported;
    vm.runInNewContext(fs.readFileSync(filename, 'utf8'), {
        define(names, build) {
            assert.equal(names.length, dependencies.length);
            exported = build(...dependencies);
        }
    }, {filename});
    return exported;
}

const Directive = amd('vendor/magento/module-page-builder/view/adminhtml/web/js/mass-converter/widget-directive-abstract.js',
    {each: (entries, fn) => Object.keys(entries).forEach(key => fn(entries[key], key))}, {});
const normalize = amd(path.join(source, 'article-ids.js'));
const Converter = amd(path.join(source, 'selection.js'), Directive, normalize);
const converter = new Converter();
const rules = {};
const field = amd(path.join(source, 'selection-field.js'), {extend: value => value},
    {addRule: (key, fn) => { rules[key] = fn; }}, text => text, normalize);

function render(mode, extra = {}) {
    return converter.toDom({selection: mode, article_ids: ' 12, 07,4 ', article_id: '13', term_id: '7', limit: '3', ...extra});
}

for (const mode of ['latest', 'popular', 'featured', 'path', 'hero', 'headlines', 'series', 'curated',
    'author', 'categories', 'topics', 'archive', 'search', 'feed', 'discussion', 'shop']) {
    const data = render(mode);
    const parsed = new Directive().parseAttributesString(data.html.slice(9, -2));
    const base = ['latest', 'popular', 'featured', 'path'].includes(mode);
    const suffix = base ? 'Placement' : 'Widget\\' + mode[0].toUpperCase() + mode.slice(1);
    assert.equal(parsed.type, 'KramKit\\Blog\\Block\\' + suffix);
    assert.equal(parsed.selection, base ? mode : undefined);
    for (const index of ['article_ids', 'article_id', 'term_id', 'limit']) {
        const input = {
            index, validation: {}, required(flag) { this.mandatory = flag; },
            visible(flag) { this.shown = flag; }, error() {}
        };
        field.updateSelection.call(input, mode);
        assert.equal(input.shown, index in parsed, mode + ' ' + index);
        if (index === 'term_id') assert.equal(input.mandatory, ['series', 'author'].includes(mode));
        if (index === 'article_id') assert.equal(input.mandatory, mode === 'shop');
    }
    assert.equal(converter.toDom(converter.fromDom({...data})).html, data.html, mode + ' round trip');
}

assert.equal(render('path').article_ids, '12,7,4');
assert.equal(render('path', {article_ids: '2,02'}).html, '');
assert.equal(render('curated', {article_ids: ''}).html, '');
assert.equal(render('shop', {article_id: '2x'}).html, '');
assert.equal(render('series', {term_id: '0'}).html, '');
assert.equal(render('author', {term_id: ''}).html, '');
assert.equal(render('hero', {article_id: ''}).html.includes('article_id'), false);
assert.equal(render('unknown').selection, 'latest');
assert.equal(rules['kramkit-item-limit']('13'), false);
assert.equal(rules['kramkit-required-term']('0'), false);
assert.equal(rules['kramkit-required-term']('7'), true);
assert.equal(rules['kramkit-article-id']('2147483648'), false);
console.log('All 16 Page Builder modes passed serialization, validation and field visibility checks.');

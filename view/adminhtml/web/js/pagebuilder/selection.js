define([
    'Magento_PageBuilder/js/mass-converter/widget-directive-abstract',
    'KramKit_Blog/js/pagebuilder/article-ids'
], function (Directive, normalizeArticleIds) {
    'use strict';
    const directive = new Directive();
    const lists = ['latest', 'popular', 'featured', 'path'];
    const widgets = ['hero', 'headlines', 'series', 'curated', 'author', 'categories', 'topics',
        'archive', 'search', 'feed', 'discussion', 'shop'];
    const id = value => /^\d{1,10}$/.test(value) && Number(value) <= 2147483647 ? String(Number(value)) : '0';

    function Selection() {}
    Selection.prototype.fromDom = function (data) {
        return data;
    };
    Selection.prototype.toDom = function (data) {
        const mode = data.selection = widgets.includes(data.selection) || lists.includes(data.selection)
            ? data.selection : 'latest';
        const params = lists.includes(mode)
            ? {type: 'KramKit\\Blog\\Block\\Placement', selection: mode}
            : {type: 'KramKit\\Blog\\Block\\Widget\\' + mode[0].toUpperCase() + mode.slice(1)};
        data.html = '';
        if (['path', 'curated'].includes(mode)) {
            params.article_ids = data.article_ids = normalizeArticleIds(data.article_ids);
            if (!params.article_ids) return data;
        } else {
            data.article_ids = undefined;
        }
        if (['latest', 'popular', 'featured', 'hero', 'headlines', 'series', 'author'].includes(mode)) {
            params.term_id = data.term_id = id(data.term_id);
            if (['series', 'author'].includes(mode) && params.term_id === '0') return data;
        } else {
            data.term_id = undefined;
        }
        if (['hero', 'shop'].includes(mode)) {
            data.article_id = id(data.article_id);
            if (data.article_id !== '0') params.article_id = data.article_id;
            else if (mode === 'shop') return data;
            else data.article_id = undefined;
        } else {
            data.article_id = undefined;
        }
        if (!['hero', 'path', 'curated', 'feed', 'search'].includes(mode)) {
            params.limit = data.limit = String(Math.max(1, Math.min(12, parseInt(data.limit, 10) || 3)));
        } else {
            data.limit = undefined;
        }
        data.html = directive.buildDirective(params);
        return data;
    };
    return Selection;
});

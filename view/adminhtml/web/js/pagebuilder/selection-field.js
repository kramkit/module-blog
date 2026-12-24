define([
    'Magento_Ui/js/form/element/abstract',
    'Magento_Ui/js/lib/validation/validator',
    'mage/translate',
    'KramKit_Blog/js/pagebuilder/article-ids'
], function (Field, validator, $t, normalizeArticleIds) {
    'use strict';

    validator.addRule('kramkit-reading-order', function (value) {
        return Boolean(normalizeArticleIds(value));
    }, $t('Enter 1–12 distinct positive article IDs separated by commas.'));

    const validId = value => /^\d{1,10}$/.test(value) && Number(value) > 0 && Number(value) <= 2147483647;
    const empty = value => value === undefined || value === null || value === '';
    validator.addRule('kramkit-article-id', value => empty(value) || validId(value), $t('Enter a positive article ID.'));
    validator.addRule('kramkit-term-id', value => empty(value) || String(value) === '0' || validId(value),
        $t('Enter a valid topic ID.'));
    validator.addRule('kramkit-required-term', validId, $t('Enter the series or author ID.'));
    validator.addRule('kramkit-item-limit', value => validId(value) && Number(value) <= 12, $t('Enter a number from 1 to 12.'));

    return Field.extend({
        defaults: {
            imports: {
                updateSelection: '${ $.provider }:data.selection'
            }
        },

        updateSelection: function (selection) {
            const visible = {
                article_ids: ['path', 'curated'].includes(selection),
                article_id: ['shop', 'hero'].includes(selection),
                term_id: ['latest', 'popular', 'featured', 'headlines', 'hero', 'series', 'author'].includes(selection),
                limit: !['path', 'curated', 'hero', 'search', 'feed'].includes(selection)
            }[this.index];
            if (this.index === 'article_id' || this.index === 'term_id') {
                const required = this.index === 'article_id' ? selection === 'shop' : ['series', 'author'].includes(selection);
                this.validation['required-entry'] = required;
                this.required(required);
                if (this.index === 'term_id') {
                    if (required) this.validation['kramkit-required-term'] = true;
                    else delete this.validation['kramkit-required-term'];
                }
            }
            this.visible(visible);
            if (!visible) {
                this.error('');
            }
        }
    });
});

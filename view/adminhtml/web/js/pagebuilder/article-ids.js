define([], function () {
    'use strict';

    return function normalizeArticleIds(value) {
        if (typeof value !== 'string' || value.length > 256) {
            return '';
        }

        const parts = value.split(',');
        if (parts.length > 12) {
            return '';
        }

        const ids = new Set();
        for (const part of parts) {
            const match = /^[\t-\r ]*0*([1-9][0-9]*)[\t-\r ]*$/.exec(part);
            if (!match || Number(match[1]) > 2147483647 || ids.has(match[1])) {
                return '';
            }
            ids.add(match[1]);
        }
        return Array.from(ids).join(',');
    };
});

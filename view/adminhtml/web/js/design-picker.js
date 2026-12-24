define([], function () {
    'use strict';

    return function (config, picker) {
        var select = document.getElementById(picker.dataset.selectId),
            note = picker.querySelector('[data-readonly-note]'),
            buttons = Array.from(picker.querySelectorAll('button[data-design]')),
            available;

        if (!select) {
            return;
        }

        available = new Set(Array.from(select.options, function (option) {
            return option.value;
        }));

        function synchronize() {
            var readOnly = select.disabled || select.hasAttribute('readonly');

            note.hidden = !readOnly;
            buttons.forEach(function (button) {
                var key = button.dataset.design;

                button.disabled = readOnly || !available.has(key);
                button.setAttribute('aria-pressed', String(select.value === key));
            });
        }

        picker.addEventListener('click', function (event) {
            var button = event.target.closest('button[data-design]');

            if (!button || button.disabled || select.disabled || select.hasAttribute('readonly')) {
                return;
            }

            if (select.value !== button.dataset.design) {
                select.value = button.dataset.design;
                select.dispatchEvent(new Event('change', {bubbles: true}));
            }
        });

        select.addEventListener('change', synchronize);
        new MutationObserver(synchronize).observe(select, {
            attributes: true,
            attributeFilter: ['disabled', 'readonly']
        });
        if (select.form) {
            select.form.addEventListener('reset', function () {
                window.setTimeout(synchronize, 0);
            });
        }

        synchronize();
        picker.hidden = false;
    };
});

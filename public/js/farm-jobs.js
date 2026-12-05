/*
 | Farm jobs (F20) and worker booking (F21). Small helpers; the pages still work without JavaScript.
 | 1. Wage fields: show the "Unit" field only for unit wages, and the task scope only for task wages.
 |    Works for every form on the page (job form, application form, counteroffer form).
 | 2. Application form: show only the chosen group's members (all groups stay visible without JavaScript;
 |    the server only accepts members of the chosen group).
 | 3. Buttons in a form marked with data-confirm: ask "are you sure?" before the form is sent.
 */
(function () {
    'use strict';

    document.querySelectorAll('[data-wage-basis]').forEach(function (basis) {
        var form = basis.closest('form') || document;
        var unitField = form.querySelector('[data-unit-label-field]');
        var scopeField = form.querySelector('[data-task-scope-field]');

        var update = function () {
            if (unitField) { unitField.hidden = basis.value !== 'unit'; }
            if (scopeField) { scopeField.hidden = basis.value !== 'task'; }
        };
        basis.addEventListener('change', update);
        update();
    });

    var groupSelect = document.querySelector('[data-group-select]');
    if (groupSelect) {
        var showChosenGroup = function () {
            document.querySelectorAll('[data-group-members]').forEach(function (box) {
                var chosen = box.getAttribute('data-group-members') === groupSelect.value;
                box.hidden = !chosen;
                // Unchosen groups' boxes are disabled too, so their ticks are never sent.
                box.querySelectorAll('input').forEach(function (input) { input.disabled = !chosen; });
            });
        };
        groupSelect.addEventListener('change', showChosenGroup);
        showChosenGroup();
    }

    document.addEventListener('submit', function (event) {
        var message = event.target.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });
})();

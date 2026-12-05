/*
 | Bulk price negotiation (F3). Progressive enhancement only: every form and link works without this file.
 |
 | 1. Error summary: move focus to it after a failed submit, so screen readers announce the problem.
 | 2. Submit once: a form's button is disabled after the first press (the server also recognises a repeated form).
 */
(function () {
    'use strict';

    var summary = document.querySelector('[data-error-summary]');
    if (summary) { summary.focus(); }

    document.querySelectorAll('form[data-submit-once]').forEach(function (form) {
        form.addEventListener('submit', function () {
            form.querySelectorAll('button[type="submit"]').forEach(function (button) {
                // After the browser has collected the form, so the pressed button is still sent.
                setTimeout(function () { button.disabled = true; }, 0);
            });
        });
    });
}());

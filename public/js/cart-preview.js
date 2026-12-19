/*
 | The header's cart icon shows a small window with the items in the cart (cart.show?preview=1).
 |   Mouse:    shown while the cursor is on the icon or the window; a click goes to the cart.
 |   Touch:    one tap opens it, another tap on the icon or anywhere outside closes it.
 |   Keyboard: Enter opens it and moves into it; Escape closes it.
 | The icon stays a normal link: on the cart page, without JavaScript, or if loading fails.
 */
(function () {
    'use strict';

    var menu = document.querySelector('[data-cart-menu]');
    if (!menu) { return; }
    var link = menu.querySelector('[data-cart-open]');
    var panel = menu.querySelector('[data-cart-panel]');
    if (new URL(link.href).pathname === window.location.pathname) { return; }

    var loading = null;   // the window is loaded once per page: the cart changes only with a new page
    var wanted = false;   // the cursor may leave before loading ends
    var timer = null;
    var pointer = '';     // 'mouse', 'touch' or 'pen'; empty for the keyboard

    link.setAttribute('aria-haspopup', 'dialog');
    link.setAttribute('aria-expanded', 'false');
    link.removeAttribute('title'); // the browser's own tooltip would cover the window

    function load() {
        loading = loading || fetch(link.href + '?preview=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) {
                if (!response.ok || response.redirected) { throw new Error('not available'); } // signed out, or an error
                return response.text();
            })
            .then(function (html) { panel.innerHTML = html; }) // our own server-rendered, escaped Blade partial
            .catch(function (error) { loading = null; throw error; });

        return loading;
    }

    function open() {
        wanted = true;
        return load().then(function () {
            if (!wanted) { return; }
            panel.hidden = false;
            link.setAttribute('aria-expanded', 'true');
        });
    }

    function close() {
        wanted = false;
        clearTimeout(timer);
        panel.hidden = true;
        link.setAttribute('aria-expanded', 'false');
    }

    // Short waits: passing over the icon opens nothing, and the cursor has time to cross the gap to the window.
    menu.addEventListener('pointerenter', function (event) {
        if (event.pointerType === 'touch') { return; }
        clearTimeout(timer);
        timer = setTimeout(function () { open().catch(function () { /* a click still opens the cart */ }); }, 100);
    });
    menu.addEventListener('pointerleave', function (event) {
        if (event.pointerType === 'touch') { return; }
        clearTimeout(timer);
        timer = setTimeout(close, 250);
    });

    link.addEventListener('pointerdown', function (event) { pointer = event.pointerType; });
    link.addEventListener('click', function (event) {
        var keyboard = event.detail === 0;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || (!keyboard && pointer !== 'touch')) { return; }
        event.preventDefault();
        if (!panel.hidden) { close(); return; }
        open().then(function () { if (keyboard) { panel.focus(); } }).catch(function () { window.location.assign(link.href); });
    });

    document.addEventListener('click', function (event) { if (!menu.contains(event.target)) { close(); } });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || panel.hidden) { return; }
        var inside = menu.contains(document.activeElement);
        close();
        if (inside) { link.focus(); }
    });
})();

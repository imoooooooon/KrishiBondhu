/*
 * The voice button (F23) can be moved (issue #139). Drag it with the mouse or a finger; when released it slides to the
 * nearest edge of the window (left, right or bottom; never the top, where it would cover the top bar) and stays fully on
 * screen, below the top bar. A short tap or click still opens the voice panel (public/js/market-voice.js is unchanged).
 * Every page load (a new page, a reload, after signing in) starts it in the bottom right corner again (Jarif's
 * decision): a move lasts until the visitor leaves the page.
 * It also starts the button's one-off animations (public/css/market-voice.css): sprouting in on the first page of a visit,
 * a ring after a tap, and a small bounce when dropped. Each class is removed when its animation ends.
 */
(function () {
    'use strict';

    var button = document.querySelector('[data-movable]');
    if (!button || !window.PointerEvent) { return; }

    var START_AFTER = 8;  // px: a smaller movement is still a tap
    var EDGE = 16;        // px kept free around the button, as in its usual corner
    var press = null;
    var justMoved = false;
    var placed = null;    // the last position set, without the hover and drag scaling getBoundingClientRect would include
    var side = null;      // the edge it was dropped on

    function clamp(value, max) { return Math.min(Math.max(value, EDGE), Math.max(EDGE, max - EDGE)); }

    function put(left, top) {
        left = clamp(left, window.innerWidth - button.offsetWidth);
        top = clamp(top, window.innerHeight - button.offsetHeight);
        button.style.left = left + 'px';
        button.style.top = top + 'px';
        button.style.right = 'auto';
        button.style.bottom = 'auto';
        placed = { left: left, top: top };
        return placed;
    }

    // The lowest point of the sticky top bar (app shell) or public header, so a dropped button never covers it.
    function belowHeader() {
        var header = document.querySelector('.topbar, .site-header');
        return Math.max(0, header ? header.getBoundingClientRect().bottom : 0) + EDGE;
    }

    // Slide to the closest of the left, right and bottom edges, keeping the position along that edge.
    function toEdge(left, top) {
        var width = button.offsetWidth;
        var height = button.offsetHeight;
        top = Math.max(top, belowHeader());
        var gaps = { left: left, right: window.innerWidth - left - width, bottom: window.innerHeight - top - height };
        side = side && arguments.length > 2 ? side : Object.keys(gaps).reduce(function (a, b) { return gaps[a] <= gaps[b] ? a : b; });
        if (side === 'left') { left = EDGE; }
        if (side === 'right') { left = window.innerWidth - width - EDGE; }
        if (side === 'bottom') { top = window.innerHeight - height - EDGE; }
        put(left, top);
    }

    function play(name) {
        button.classList.remove(name);
        void button.offsetWidth; // restart the animation when the same class comes back quickly
        button.classList.add(name);
    }
    button.addEventListener('animationend', function (event) {
        if (event.target === button && event.pseudoElement === '' && event.animationName === 'voice-land') { button.classList.remove('is-landing'); }
        if (event.pseudoElement === '::after') { button.classList.remove('is-tapped', 'is-arriving'); }
    });

    button.addEventListener('pointerdown', function (event) {
        if (event.button !== 0) { return; }
        var size = button.getBoundingClientRect();
        press = { id: event.pointerId, x: event.clientX, y: event.clientY, dx: event.clientX - size.left, dy: event.clientY - size.top, moving: false };
        // Keep the pointer from the start: a quick flick leaves the button before it counts as a drag.
        try { button.setPointerCapture(event.pointerId); } catch (e) { /* the pointer is already gone */ }
        // A mouse press would otherwise let Chrome start dragging a link under the button, which cancels the move.
        if (event.pointerType === 'mouse') { event.preventDefault(); }
    });
    window.addEventListener('dragstart', function (event) { if (press) { event.preventDefault(); } }, true);

    button.addEventListener('pointermove', function (event) {
        if (!press || event.pointerId !== press.id) { return; }
        if (!press.moving) {
            if (Math.hypot(event.clientX - press.x, event.clientY - press.y) < START_AFTER) { return; }
            press.moving = true;
            button.classList.add('is-moving');
        }
        put(event.clientX - press.dx, event.clientY - press.dy);
    });

    function drop(event) {
        if (!press || event.pointerId !== press.id) { return; }
        var moved = press.moving;
        press = null;
        if (!moved) { play('is-tapped'); return; }
        button.classList.remove('is-moving');
        side = null;
        button.classList.add('is-snapping');
        toEdge(placed.left, placed.top);
        window.setTimeout(function () { button.classList.remove('is-snapping'); }, 400);
        play('is-landing');
        justMoved = true;
        window.setTimeout(function () { justMoved = false; }, 400);
    }
    button.addEventListener('pointerup', drop);
    button.addEventListener('pointercancel', drop);

    // The click that ends a drag must not open the panel. Capturing on window runs before the button's own listener.
    window.addEventListener('click', function (event) {
        if (justMoved && button.contains(event.target)) {
            justMoved = false;
            event.stopPropagation();
            event.preventDefault();
        }
    }, true);

    // A smaller window (or turning the phone) must not leave a moved button off screen.
    window.addEventListener('resize', function () { if (placed) { toEdge(placed.left, placed.top, true); } });
    try {
        if (!window.sessionStorage.getItem('kb-voice-arrived')) {
            window.sessionStorage.setItem('kb-voice-arrived', '1');
            play('is-arriving');
        }
    } catch (e) { /* no storage: no greeting */ }
}());

/*
 | "Today in the markets" (আজ বাজারে) news slider on the landing page (issue #71). Progressive enhancement: without this file the
 | slides still scroll sideways and snap. Adds arrows, dots, a Pause/Play button, arrow keys and autoplay.
 | Autoplay moves every 6 seconds through the slides once, then stops (the design system allows no looping
 | animation). It waits while the slider is hovered or focused, and is off for "reduce motion" and low-data mode.
 */
(function () {
    'use strict';

    var slider = document.querySelector('[data-news-slider]');
    var track = slider && slider.querySelector('[data-news-track]');
    if (!track) { return; }

    var slides = Array.prototype.slice.call(track.querySelectorAll('[data-news-slide]'));
    var dots = Array.prototype.slice.call(slider.querySelectorAll('[data-news-dot]'));
    var pauseButton = slider.querySelector('[data-news-pause]');
    if (slides.length < 2) { return; }

    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
        || document.documentElement.hasAttribute('data-low-data');
    var DELAY = 6000;
    var current = 0;
    var timer = null;
    var stopped = reduceMotion; // the visitor pressed Pause, or motion is off, or the run has finished
    var holding = false;        // hovered or focused: wait, but do not stop for good

    function show(index, userChose) {
        current = Math.max(0, Math.min(slides.length - 1, index));
        track.scrollTo({ left: slides[current].offsetLeft - track.offsetLeft, behavior: reduceMotion ? 'auto' : 'smooth' });
        mark(current);
        if (userChose) { stop(); }
    }

    function mark(index) {
        dots.forEach(function (dot, i) {
            if (i === index) { dot.setAttribute('aria-current', 'true'); } else { dot.removeAttribute('aria-current'); }
        });
    }

    function schedule() {
        clearTimeout(timer);
        if (stopped || holding) { return; }
        timer = setTimeout(function () {
            if (current >= slides.length - 1) { stop(); return; } // once through, then stop
            show(current + 1, false);
            schedule();
        }, DELAY);
    }

    function stop() {
        stopped = true;
        clearTimeout(timer);
        track.setAttribute('aria-live', 'polite'); // the visitor is in control: announce the slide they move to
        if (pauseButton) {
            pauseButton.setAttribute('aria-pressed', 'true');
            pauseButton.textContent = pauseButton.getAttribute('data-play-label');
        }
    }

    // The slide in view after a swipe or scroll by hand.
    var scrollEnd = null;
    track.addEventListener('scroll', function () {
        clearTimeout(scrollEnd);
        scrollEnd = setTimeout(function () {
            var index = Math.round(track.scrollLeft / track.clientWidth);
            if (index !== current) { current = index; mark(current); }
        }, 100);
    }, { passive: true });

    track.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowRight') { event.preventDefault(); show(current + 1, true); }
        if (event.key === 'ArrowLeft') { event.preventDefault(); show(current - 1, true); }
    });
    track.addEventListener('touchstart', stop, { passive: true }); // a swipe means the visitor took over

    var prev = slider.querySelector('[data-news-prev]');
    var next = slider.querySelector('[data-news-next]');
    if (prev) { prev.addEventListener('click', function () { show(current - 1, true); }); }
    if (next) { next.addEventListener('click', function () { show(current + 1, true); }); }
    dots.forEach(function (dot) {
        dot.addEventListener('click', function () { show(parseInt(dot.getAttribute('data-news-dot'), 10), true); });
    });

    if (pauseButton) {
        pauseButton.setAttribute('data-pause-label', pauseButton.textContent.trim());
        pauseButton.addEventListener('click', function () {
            if (stopped) {
                stopped = false;
                track.setAttribute('aria-live', 'off');
                pauseButton.setAttribute('aria-pressed', 'false');
                pauseButton.textContent = pauseButton.getAttribute('data-pause-label');
                if (current >= slides.length - 1) { show(0, false); }
                schedule();
            } else {
                stop();
            }
        });
        if (reduceMotion) { stop(); }
    }

    slider.addEventListener('mouseenter', function () { holding = true; clearTimeout(timer); });
    slider.addEventListener('mouseleave', function () { holding = false; schedule(); });
    slider.addEventListener('focusin', function () { holding = true; clearTimeout(timer); });
    slider.addEventListener('focusout', function (event) {
        if (!slider.contains(event.relatedTarget)) { holding = false; schedule(); }
    });

    schedule();
})();

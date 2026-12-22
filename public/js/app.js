/*
 * Krishi Bondhu — small, dependency-free browser behaviour for the shell.
 * Everything here is progressive enhancement: pages work without JavaScript.
 * Feature-specific scripts belong in their own file in public/js/, loaded only on the pages that need them.
 *
 * 1. Theme (light / dark)            5. Messages carried over from a popup
 * 2. Public header menu (visitors)   6. Popup forms, on the page that opens them (docs/design-system.md §5.2)
 * 3. App shell sidebar (signed in)   7. Popup forms, inside the popup (the embedded page)
 * 4. Header shadow, reveal, same-page links from the top, design-system language preview
 */
(function () {
    'use strict';

    var root = document.documentElement;

    function storageGet(key) { try { return window.localStorage.getItem(key); } catch (e) { return null; } }
    function storageSet(key, value) { try { window.localStorage.setItem(key, value); } catch (e) { /* storage unavailable */ } }

    // 1. Theme: light / dark, remembered per browser. The initial value is set inline in <head> to avoid a flash.
    function setTheme(theme) {
        root.setAttribute('data-theme', theme);
        storageSet('kb-theme', theme);
        document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
            button.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
        });
    }

    // 3. App shell sidebar: a drawer below 1050 px; its groups remember being folded.
    var shell = document.querySelector('[data-app-shell]');
    var scrim = shell ? shell.querySelector('.app-shell__scrim') : null;

    function setSidebar(open) {
        if (!shell) { return; }
        shell.toggleAttribute('data-sidebar-open', open);
        if (scrim) { scrim.hidden = !open; }
        document.querySelectorAll('[data-sidebar-toggle]').forEach(function (button) {
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        if (open) {
            var target = shell.querySelector('.side-nav__link[aria-current="page"]') || shell.querySelector('.side-nav__link');
            if (target) { target.focus(); }
        }
    }

    if (shell) {
        var folded = [];
        try { folded = JSON.parse(storageGet('kb-nav-folded') || '[]') || []; } catch (e) { folded = []; }
        shell.querySelectorAll('[data-nav-group]').forEach(function (group) {
            var key = group.getAttribute('data-nav-group');
            if (folded.indexOf(key) !== -1 && !group.hasAttribute('data-has-current')) { group.removeAttribute('open'); }
            group.addEventListener('toggle', function () {
                folded = folded.filter(function (k) { return k !== key; });
                if (!group.open) { folded.push(key); }
                storageSet('kb-nav-folded', JSON.stringify(folded));
            });
        });
    }

    document.addEventListener('click', function (event) {
        var themeButton = event.target.closest('[data-theme-toggle]');
        if (themeButton) {
            setTheme(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
            return;
        }

        // 2. Public header menu.
        var menuButton = event.target.closest('[data-menu-toggle]');
        if (menuButton) {
            var header = menuButton.closest('.site-header');
            var open = !header.hasAttribute('data-open');
            header.toggleAttribute('data-open', open);
            menuButton.setAttribute('aria-expanded', open ? 'true' : 'false');
            return;
        }

        if (event.target.closest('[data-sidebar-toggle]')) {
            setSidebar(!shell.hasAttribute('data-sidebar-open'));
            return;
        }
        if (event.target.closest('[data-sidebar-close]')) {
            setSidebar(false);
            var toggle = document.querySelector('[data-sidebar-toggle]');
            if (toggle) { toggle.focus(); }
            return;
        }

        // Design-system page: preview a region in English or Bangla.
        var langButton = event.target.closest('[data-preview-lang]');
        if (langButton) {
            var region = document.getElementById(langButton.getAttribute('aria-controls'));
            if (region) {
                region.setAttribute('lang', langButton.getAttribute('data-preview-lang'));
                langButton.parentElement.querySelectorAll('[data-preview-lang]').forEach(function (b) {
                    b.setAttribute('aria-pressed', b === langButton ? 'true' : 'false');
                });
            }
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') { return; }
        var header = document.querySelector('.site-header[data-open]');
        if (header) {
            header.removeAttribute('data-open');
            var button = header.querySelector('[data-menu-toggle]');
            if (button) { button.setAttribute('aria-expanded', 'false'); button.focus(); }
        }
        if (shell && shell.hasAttribute('data-sidebar-open')) {
            setSidebar(false);
            var toggle = document.querySelector('[data-sidebar-toggle]');
            if (toggle) { toggle.focus(); }
        }
    });

    // 4. The public header gains a hairline and shadow once the page scrolls.
    var siteHeader = document.querySelector('.site-header');
    if (siteHeader) {
        var onScroll = function () { siteHeader.toggleAttribute('data-scrolled', window.scrollY > 4); };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    // Once-only reveal for elements marked data-reveal.
    var revealed = document.querySelectorAll('[data-reveal]');
    if ('IntersectionObserver' in window && revealed.length) {
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { rootMargin: '0px 0px -10% 0px' });
        revealed.forEach(function (el) { observer.observe(el); });
    } else {
        revealed.forEach(function (el) { el.classList.add('is-visible'); });
    }

    // A link to the page being shown (the current sidebar item, the logo on the landing page) reloads it from the top.
    // Browsers treat such a click as a reload and would keep the scroll position. Listening on window runs after the
    // popup handlers, so a link they took over (defaultPrevented) is left alone.
    window.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
        var link = event.target.closest('a[href]');
        if (!link || link.target || link.hash || link.hasAttribute('download')) { return; }
        if (link.origin + link.pathname === window.location.origin + window.location.pathname) { window.scrollTo(0, 0); }
    });

    setTheme(root.getAttribute('data-theme') || 'light');

    // Shared helpers for the popup -------------------------------------------------------------------------------
    function address(href) {
        try { var url = new URL(href, window.location.href); return url.origin + url.pathname.replace(/\/+$/, '') + url.search; } catch (e) { return href; }
    }

    // 5. A message ("Listing saved.") that a popup brought back to this page.
    (function () {
        var saved = null;
        try { saved = JSON.parse(window.sessionStorage.getItem('kb-flash') || 'null'); window.sessionStorage.removeItem('kb-flash'); } catch (e) { saved = null; }
        var main = document.getElementById('main');
        if (!saved || !main || saved.address !== address(window.location.href) || main.querySelector('[data-flash]')) { return; }
        var wrap = document.createElement('div');
        wrap.className = 'container mb-6';
        if (main.firstElementChild && main.firstElementChild.classList.contains('container--narrow')) { wrap.classList.add('container--narrow'); }
        wrap.setAttribute('data-flash', '');
        wrap.innerHTML = saved.html; // HTML rendered by our own server for this message (escaped there).
        main.insertBefore(wrap, main.firstChild);
    })();

    // 6. Popup forms: on wide screens, create and edit pages open over the current page -----------------------------
    // The form page loads in an iframe in the embedded layout, so its own validation, scripts and messages work
    // unchanged. Short forms get a centred modal, long ones (more than 6 fields, or a file upload) a side sheet.
    // A link can ask for one with data-popup="modal" / "sheet", opt in with data-popup, or opt out with data-popup="off".
    var dialog = document.querySelector('[data-popup-dialog]');
    var wide = window.matchMedia('(min-width: 850px)');
    var popup = null;

    function popupAddress(url) { return /\/(create|edit)\/?$/.test(url.pathname); }

    function wantsPopup(link) {
        if (!dialog || !wide.matches || link.hasAttribute('download') || link.closest('[data-popup-dialog]')) { return false; }
        var target = link.getAttribute('target');
        if (target && target !== '_self') { return false; }
        var mode = link.getAttribute('data-popup');
        if (mode === 'off') { return false; }
        var url;
        try { url = new URL(link.href, window.location.href); } catch (e) { return false; }
        if (url.origin !== window.location.origin) { return false; }
        return mode !== null || popupAddress(url);
    }

    if (dialog) {
        var titleEl = dialog.querySelector('[data-popup-title]');
        var subtitleEl = dialog.querySelector('[data-popup-subtitle]');
        var bodyEl = dialog.querySelector('[data-popup-body]');
        var fullLink = dialog.querySelector('[data-popup-full]');
        var loadingText = titleEl.textContent;

        var setShape = function (shape) {
            dialog.classList.remove('popup--loading', 'popup--modal', 'popup--sheet');
            dialog.classList.add('popup--' + shape);
        };

        var fieldCount = function (doc) {
            return doc.querySelectorAll('main input:not([type="hidden"]):not([type="submit"]):not([type="button"]), main select, main textarea').length;
        };

        var fitFrame = function () {
            if (!popup || popup.shape !== 'modal' || !popup.frame) { return; }
            var doc;
            try { doc = popup.frame.contentDocument; } catch (e) { return; }
            if (!doc || !doc.body) { return; }
            var header = dialog.querySelector('.popup__header');
            var max = window.innerHeight - 48 - (header ? header.offsetHeight : 0);
            popup.frame.style.height = Math.min(Math.ceil(doc.body.getBoundingClientRect().height), max) + 'px';
        };

        var closePopup = function () {
            if (!popup) { return; }
            var closing = popup;
            popup = null;
            if (closing.observer) { closing.observer.disconnect(); }
            if (dialog.open) { dialog.close(); }
            if (closing.frame) { closing.frame.remove(); }
            setShape('loading');
            titleEl.textContent = loadingText;
            if (!closing.done) {
                // Loading the form told the server "the last page was the form". Point it back at this page, so a
                // later failed form here returns here (Laravel's redirect()->back()).
                window.fetch(window.location.href, { credentials: 'same-origin', headers: { 'X-KB-Embed': '1' } }).catch(function () {});
                if (closing.trigger && document.contains(closing.trigger)) { closing.trigger.focus(); }
            }
        };

        var finish = function (target, flashHtml) {
            if (!popup) { return; }
            popup.done = true;
            // A form that returns to itself (for example "Saved" on the same edit page) refreshes this page instead.
            if (address(target) === address(popup.url)) { target = window.location.href; }
            if (flashHtml) {
                try { window.sessionStorage.setItem('kb-flash', JSON.stringify({ address: address(target), html: flashHtml })); } catch (e) { /* no message */ }
            }
            setShape('loading');
            titleEl.textContent = loadingText;
            window.location.assign(target);
        };

        var openPopup = function (url, trigger) {
            if (popup) { closePopup(); }
            var asked = trigger ? trigger.getAttribute('data-popup') : null;
            popup = { url: url, trigger: trigger, frame: null, observer: null, shape: (asked === 'modal' || asked === 'sheet') ? asked : null, done: false, shown: false };
            setShape('loading');
            titleEl.textContent = loadingText;
            subtitleEl.hidden = true;
            fullLink.href = url;

            var frame = document.createElement('iframe');
            frame.className = 'popup__frame';
            frame.title = (trigger && trigger.textContent.trim()) || loadingText;
            frame.src = url;
            frame.addEventListener('load', function () {
                if (!popup || popup.frame !== frame) { return; }
                var doc = null;
                try { doc = frame.contentDocument; } catch (e) { doc = null; }
                if (!doc || !doc.documentElement.classList.contains('is-embedded')) {
                    // This page cannot be shown in a popup (or the browser did not say it was one): open it normally.
                    var href = popup.url;
                    try { if (frame.contentWindow.location.href !== 'about:blank') { href = frame.contentWindow.location.href; } } catch (e) { /* keep */ }
                    popup.done = true;
                    window.location.assign(href);
                }
            });
            bodyEl.appendChild(frame);
            popup.frame = frame;
            if (!dialog.open) { dialog.showModal(); }
        };

        // Called by the embedded page (section 7).
        window.KBPopup = {
            ready: function (win) {
                if (!popup || !popup.frame || popup.frame.contentWindow !== win) { return; }
                var doc = win.document;

                // The popup header shows the page's title and first line; they are hidden (not removed) inside.
                var h1 = doc.querySelector('main h1');
                titleEl.textContent = h1 ? h1.textContent.trim() : doc.title.split(' · ')[0];
                if (h1) { h1.classList.add('visually-hidden'); }
                var lead = h1 ? h1.parentElement.querySelector(':scope > p.t-muted') : null;
                subtitleEl.hidden = !lead;
                if (lead) { subtitleEl.textContent = lead.textContent.trim(); lead.classList.add('visually-hidden'); }
                popup.frame.title = titleEl.textContent;
                if (popup.url) { fullLink.href = popup.url; }

                if (!popup.shape) {
                    popup.shape = (fieldCount(doc) > 6 || doc.querySelector('main input[type="file"]')) ? 'sheet' : 'modal';
                }
                setShape(popup.shape);

                // Keep the form's own buttons in reach: the last block of the main form, when it holds the submit button.
                var forms = Array.prototype.slice.call(doc.querySelectorAll('main form'));
                var mainForm = forms.sort(function (a, b) { return b.elements.length - a.elements.length; })[0];
                var last = mainForm ? mainForm.lastElementChild : null;
                if (last && last.querySelector('button[type="submit"], button:not([type])') && fieldCount(doc) > 3) {
                    last.setAttribute('data-popup-actions', '');
                }

                if (popup.observer) { popup.observer.disconnect(); popup.observer = null; }
                if (popup.shape === 'modal') {
                    fitFrame();
                    if (win.ResizeObserver) {
                        popup.observer = new win.ResizeObserver(fitFrame);
                        popup.observer.observe(doc.body);
                    }
                } else {
                    popup.frame.style.height = '';
                }

                // Focus: the page may already have moved it (an error summary). Otherwise the first field.
                if (!doc.activeElement || doc.activeElement === doc.body) {
                    var field = doc.querySelector('main [aria-invalid="true"]') ||
                        doc.querySelector('main input:not([type="hidden"]):not([type="file"]):not([type="radio"]):not([type="checkbox"]):not([disabled]), main select:not([disabled]), main textarea:not([disabled])');
                    if (field && !popup.shown) {
                        field.focus({ preventScroll: true });
                    } else {
                        win.focus();
                    }
                }
                popup.shown = true;
            },

            // The server answered a form sent from the popup. 'stay': show the answer in the popup (errors, a result).
            decide: function (response) {
                if (!popup) { return 'done'; }
                if (response.status < 400 && response.type.indexOf('text/html') === -1) { finish(response.url, null); return 'done'; }
                var parsed = new DOMParser().parseFromString(response.html, 'text/html');
                var errors = parsed.querySelector('main [aria-invalid="true"], main [data-error-summary], main .field__error, main .alert--danger');
                var samePage = address(response.url) === address(popup.url);
                if (response.status >= 400 || !response.redirected || (samePage && errors)) {
                    popup.url = response.url;
                    return 'stay';
                }
                var flash = parsed.querySelector('[data-flash]');
                finish(response.url, flash ? flash.innerHTML : null);
                return 'done';
            },

            // A link inside the popup: another form stays in the popup, "Cancel" closes it, anything else opens here.
            navigate: function (href, isCancel) {
                if (!popup) { window.location.assign(href); return; }
                var url;
                try { url = new URL(href, window.location.href); } catch (e) { return; }
                if (url.origin === window.location.origin && popupAddress(url) && !isCancel) {
                    popup.url = url.href;
                    popup.shown = false;
                    fullLink.href = url.href;
                    setShape('loading');
                    popup.frame.contentWindow.location.replace(url.href);
                    return;
                }
                if (isCancel || address(url.href) === address(window.location.href)) { closePopup(); return; }
                popup.done = true;
                window.location.assign(url.href);
            },

            close: function () { closePopup(); }
        };

        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
            var link = event.target.closest('a[href]');
            if (!link || !wantsPopup(link)) { return; }
            event.preventDefault();
            openPopup(link.href, link);
        });

        dialog.addEventListener('close', function () { if (popup) { closePopup(); } });
        // A click on the dimmed page around the popup closes it.
        dialog.addEventListener('click', function (event) { if (event.target === dialog) { closePopup(); } });
        window.addEventListener('resize', fitFrame);
    }

    // 7. Inside a popup: report to the page that opened it, and send forms without leaving the popup -----------------
    var opener = null;
    try {
        if (root.classList.contains('is-embedded') && window.parent !== window && window.parent.KBPopup) { opener = window.parent.KBPopup; }
    } catch (e) { opener = null; }

    if (opener) {
        opener.ready(window);

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !event.defaultPrevented) { opener.close(); }
        });

        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
            var link = event.target.closest('a[href]');
            if (!link) { return; }
            var href = link.getAttribute('href');
            if (!href || href.charAt(0) === '#' || link.hasAttribute('download') || (link.target && link.target !== '_self')) { return; }
            event.preventDefault();
            // A button-styled link inside a form is its "Cancel" / "Back".
            opener.navigate(link.href, !!link.closest('form') && link.classList.contains('btn'));
        });

        // Listen on window, so the page's own submit handlers (for example "Are you sure?") run first.
        window.addEventListener('submit', function (event) {
            if (event.defaultPrevented) { return; }
            var form = event.target;
            if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post' || form.getAttribute('target')) { return; }
            var submitter = event.submitter || null;
            var data;
            try { data = submitter ? new FormData(form, submitter) : new FormData(form); } catch (e) { data = new FormData(form); }
            if (submitter && submitter.name && !data.has(submitter.name)) { data.append(submitter.name, submitter.value); }
            event.preventDefault();
            document.body.setAttribute('aria-busy', 'true');
            var anchor = '';
            try { anchor = new URL(form.action).hash.slice(1); } catch (e) { anchor = ''; }

            window.fetch(form.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { 'X-KB-Embed': '1', 'Accept': 'text/html,application/xhtml+xml' }
            }).then(function (response) {
                return response.text().then(function (html) {
                    return { url: response.url, redirected: response.redirected, status: response.status, type: response.headers.get('Content-Type') || '', html: html };
                });
            }).then(function (answer) {
                if (opener.decide(answer) === 'stay') {
                    // Show the server's answer here without adding a browser history entry.
                    document.open();
                    document.write(answer.html);
                    document.close();
                    // Like a normal submit, go to the form's #anchor (for example the result) or to the top.
                    var target = anchor ? document.getElementById(anchor) : null;
                    if (target) { target.scrollIntoView(); } else { window.scrollTo(0, 0); }
                }
            }).catch(function () {
                // Could not reach the server this way: send the form the ordinary way.
                document.body.removeAttribute('aria-busy');
                form.submit();
            });
        });
    }
})();

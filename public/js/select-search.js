/*
 | Type-to-search for long dropdowns. <x-ui.select> marks a select with data-select-search when it has more than 5 choices.
 | The select itself stays on the page: it still shows the chosen value and sends it with the form, so labels, validation
 | and other scripts work as before. This file only replaces the list that opens: a search box with every option under it.
 | Without JavaScript the browser's own list opens.
 */
(function () {
    'use strict';

    // Bangla text can be stored in two ways (য় as one or two characters), and many people leave out the chandrabindu
    // (পেয়াজ for পেঁয়াজ). Both sides of a comparison go through here, so those differences do not matter.
    function plain(text) {
        return text.normalize('NFC').toLowerCase()
            .replace(/[\u0981\u200C\u200D]/g, '')
            .replace(/[০-৯]/g, function (digit) { return '০১২৩৪৫৬৭৮৯'.indexOf(digit); })
            .replace(/[^\p{L}\p{M}\p{N}]+/gu, ' ').trim();
    }

    // Every typed word must be found. Options where each one starts a word come first; the rest follow.
    // For a single letter the rest is left out, because one letter is inside almost every name.
    function search(items, query) {
        var words = plain(query).split(' ').filter(Boolean);
        var starts = [];
        var contains = [];
        items.forEach(function (item) {
            if (words.every(function (word) { return (' ' + item.text).includes(' ' + word); })) {
                starts.push(item);
            } else if (words.every(function (word) { return item.text.includes(word); })) {
                contains.push(item);
            }
        });
        return starts.length && words.join('').length < 2 ? starts : starts.concat(contains);
    }

    function enhance(select, number) {
        var wrap = document.createElement('div');
        var cover = document.createElement('span');   // takes clicks and taps, so the browser's own list does not open
        var panel = document.createElement('div');
        var input = document.createElement('input');
        var list = document.createElement('ul');
        var empty = document.createElement('p');
        var items = [];
        var shown = [];
        var active = null;

        wrap.className = 'select-search';
        cover.className = 'select-search__cover';
        panel.className = 'select-search__panel';
        panel.hidden = true;
        panel.tabIndex = -1;

        input.type = 'text';
        input.className = 'input';
        input.placeholder = select.dataset.selectSearch;
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-label', select.dataset.selectSearch);
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'true');

        list.className = 'select-search__list';
        list.id = 'select-search-' + number;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', select.labels.length ? select.labels[0].textContent.trim() : select.dataset.selectSearch);
        input.setAttribute('aria-controls', list.id);

        empty.className = 'select-search__empty';
        empty.setAttribute('role', 'status');

        select.before(wrap);
        panel.append(input, list, empty);
        wrap.append(select, cover, panel);

        function setActive(item) {
            if (active) { active.row.removeAttribute('data-active'); }
            active = item || null;
            if (active) {
                active.row.setAttribute('data-active', '');
                input.setAttribute('aria-activedescendant', active.row.id);
                // Scroll the list only, never the page.
                var row = active.row.getBoundingClientRect();
                var box = list.getBoundingClientRect();
                if (row.top < box.top) { list.scrollTop -= box.top - row.top; }
                if (row.bottom > box.bottom) { list.scrollTop += row.bottom - box.bottom; }
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function render() {
            var searching = plain(input.value) !== '';
            shown = searching ? search(items, input.value) : items;
            list.replaceChildren.apply(list, shown.map(function (item) { return item.row; }));
            list.hidden = shown.length === 0;
            empty.textContent = shown.length ? '' : select.dataset.noMatch;
            empty.hidden = shown.length > 0;
            list.scrollTop = 0;
            setActive(searching ? shown[0] : shown.find(function (item) { return item.option.selected; }));
        }

        function open(typed, touch) {
            if (select.disabled || !panel.hidden) { return; }
            items = Array.from(select.options).filter(function (option) { return !option.disabled; }).map(function (option, index) {
                var row = document.createElement('li');
                row.className = 'select-search__option';
                row.id = list.id + '-' + index;
                row.setAttribute('role', 'option');
                row.setAttribute('aria-selected', option.selected ? 'true' : 'false');
                row.textContent = option.text;
                var item = { option: option, row: row, text: plain(option.dataset.keywords || option.text) };
                row.addEventListener('click', function () { choose(item, touch); });
                return item;
            });
            input.value = typed || '';
            panel.hidden = false;
            render();
            // On a phone, focusing the box would open the keyboard over the list. There, tap the box to type.
            (touch ? panel : input).focus({ preventScroll: true });
            panel.scrollIntoView({ block: 'nearest' });
        }

        function close(refocus) {
            panel.hidden = true;
            if (refocus) { select.focus({ preventScroll: true }); }
        }

        function choose(item, touch) {
            var changed = !item.option.selected;
            select.value = item.option.value;
            close(!touch); // focusing a select on a phone can open the phone's own list
            if (changed) {
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        cover.addEventListener('click', function (event) {
            if (panel.hidden) { open('', event.pointerType === 'touch'); } else { close(true); }
        });

        // With the keyboard: the usual keys open the list, and typing on the closed field starts a search.
        select.addEventListener('keydown', function (event) {
            if (event.ctrlKey || event.metaKey || event.isComposing) { return; }
            var typed = event.key.length === 1 && event.key !== ' ' && !event.altKey;
            if (typed || [' ', 'ArrowDown', 'ArrowUp', 'F4'].includes(event.key)) {
                event.preventDefault();
                open(typed ? event.key : '');
            }
        });

        panel.addEventListener('keydown', function (event) {
            var move = { ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (event.isComposing) { return; }
            if (move && shown.length) {
                event.preventDefault();
                var next = active ? shown.indexOf(active) + move : (move > 0 ? 0 : shown.length - 1);
                setActive(shown[(next + shown.length) % shown.length]);
            } else if (event.key === 'Enter') {
                event.preventDefault(); // never send the form from the search box
                if (active) { choose(active); }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(true);
            } else if (event.key === 'Tab') {
                close(true); // the browser then moves on from the select
            }
        });

        // The form must not see typing in the search box as a change to one of its fields.
        input.addEventListener('input', function (event) { event.stopPropagation(); render(); });
        input.addEventListener('change', function (event) { event.stopPropagation(); });

        document.addEventListener('pointerdown', function (event) {
            if (!panel.hidden && !wrap.contains(event.target)) { close(false); }
        });
    }

    document.querySelectorAll('select[data-select-search]').forEach(enhance);
})();

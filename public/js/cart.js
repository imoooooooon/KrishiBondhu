/*
 | Cart (F5): the tick boxes. "Select all" for one seller, and the subtotal of the ticked items.
 | Without JavaScript the boxes still work: the form sends the ticked items and the server calculates every amount.
 | Unticked items are remembered in this tab, so changing a quantity (which reloads the page) does not tick them again.
 */
(function () {
    'use strict';

    var KEY = 'kb-cart-unticked';
    var format = new Intl.NumberFormat(document.documentElement.lang === 'bn' ? 'bn-BD' : 'en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function load() { try { return JSON.parse(sessionStorage.getItem(KEY)) || []; } catch (e) { return []; } }
    function save(ids) { try { sessionStorage.setItem(KEY, JSON.stringify(ids)); } catch (e) { /* private mode: not remembered */ } }

    document.querySelectorAll('[data-cart-group]').forEach(function (group) {
        var boxes = Array.prototype.slice.call(group.querySelectorAll('[data-cart-item]:not(:disabled)'));
        var all = group.querySelector('[data-select-all]');
        var allBox = all && all.querySelector('input');
        var total = group.querySelector('[data-cart-total] span:nth-child(2)');
        var button = group.querySelector('form[id^="review-"] button');

        function update() {
            var ticked = boxes.filter(function (box) { return box.checked; });
            // Whole poisha, so adding never loses a fraction.
            var poisha = ticked.reduce(function (sum, box) { return sum + Number(box.dataset.subtotal.replace('.', '')); }, 0);
            total.textContent = format.format(poisha / 100);
            if (button) { button.disabled = ticked.length === 0; }
            if (allBox) {
                allBox.checked = ticked.length === boxes.length;
                allBox.indeterminate = ticked.length > 0 && ticked.length < boxes.length;
            }
        }

        function remember() {
            var ids = boxes.map(function (box) { return box.value; });
            var off = boxes.filter(function (box) { return !box.checked; }).map(function (box) { return box.value; });
            save(load().filter(function (id) { return ids.indexOf(id) === -1; }).concat(off));
            update();
        }

        var unticked = load();
        boxes.forEach(function (box) {
            box.checked = unticked.indexOf(box.value) === -1;
            box.addEventListener('change', remember);
        });
        if (allBox) {
            all.hidden = false;
            allBox.addEventListener('change', function () {
                boxes.forEach(function (box) { box.checked = allBox.checked; });
                remember();
            });
        }
        if (boxes.length) { update(); }
        window.addEventListener('pageshow', function () { if (boxes.length) { update(); } });
    });
})();

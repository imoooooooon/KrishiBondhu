/*
 | Market price comparison (F13), market-prices.compare. Progressive enhancement only: typing a place works without
 | this file, and the prices always show.
 | - "Use my current location" asks the browser for the visitor's position (the browser asks permission first), puts
 |   it in the form's hidden lat/lng fields and sends the form.
 | - When a product is chosen but no location (data-auto-locate), the same happens on its own, once: a refusal is
 |   remembered for this browser tab (sessionStorage), so the visitor is not asked again on every comparison.
 | - "Pin my location on the map" opens a map (Leaflet, OpenStreetMap pictures, loaded only when opened); a click sets
 |   the pin and the hidden fields, and "Compare" uses it.
 | The position goes only to our page in the URL; it is rounded on the server and never stored. Browsers allow
 | location only on https:// pages or on localhost.
 */
(function () {
    'use strict';

    var form = document.querySelector('[data-compare-form]');
    if (!form) { return; }

    var status = form.querySelector('[data-location-status]');
    var button = form.querySelector('[data-use-location]');
    var refusedKey = 'kb-compare-location-refused';

    function say(message) {
        if (!status || !message) { return; }
        status.textContent = message;
        status.hidden = false;
    }

    function setPosition(lat, lng) {
        [['[data-location-lat]', lat.toFixed(5)], ['[data-location-lng]', lng.toFixed(5)], ['[data-location-place]', '']]
            .forEach(function (pair) {
                var input = form.querySelector(pair[0]);
                if (input) { input.value = pair[1]; input.disabled = false; }
            });
        var query = form.querySelector('[data-location-query]');
        if (query) { query.value = ''; } // a typed place would win over the position
    }

    function useLocation(automatic) {
        if (!('geolocation' in navigator)) {
            if (!automatic) { say(status.dataset.unsupported); }
            return;
        }
        if (button) { button.disabled = true; }
        say(status.dataset.finding);

        navigator.geolocation.getCurrentPosition(function (position) {
            setPosition(position.coords.latitude, position.coords.longitude);
            form.submit();
        }, function (error) {
            if (button) { button.disabled = false; }
            if (error.code === error.PERMISSION_DENIED) {
                try { window.sessionStorage.setItem(refusedKey, '1'); } catch (e) { /* private mode: ask again next time */ }
                say(status.dataset.denied);
            } else {
                say(status.dataset.failed);
            }
        }, { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 });
    }

    if (button) {
        button.addEventListener('click', function () { useLocation(false); });
    }

    var refused = false;
    try { refused = window.sessionStorage.getItem(refusedKey) === '1'; } catch (e) { /* no storage: ask */ }
    if (form.hasAttribute('data-auto-locate') && !refused) {
        useLocation(true);
    }

    // The map: built the first time it is opened, so its pictures are only downloaded when wanted.
    var box = form.querySelector('[data-compare-map-box]');
    var element = form.querySelector('[data-compare-map]');
    var map = null;
    var you = null;

    function pin(latlng) {
        if (you) {
            you.setLatLng(latlng);
        } else {
            you = window.L.circleMarker(latlng, { radius: 9, className: 'markets-map__you' })
                .bindTooltip(element.dataset.youLabel)
                .addTo(map);
        }
    }

    if (box && element) {
        box.addEventListener('toggle', function () {
            if (!box.open || map || !window.L) { return; }

            map = window.L.map(element, { scrollWheelZoom: false });
            window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            }).addTo(map);

            if (element.dataset.youLat && element.dataset.youLng) {
                var current = window.L.latLng(parseFloat(element.dataset.youLat), parseFloat(element.dataset.youLng));
                pin(current);
                map.setView(current, 11);
            } else {
                map.fitBounds([[20.6, 88.0], [26.6, 92.7]]); // Bangladesh
            }

            map.on('click', function (event) {
                pin(event.latlng);
                setPosition(event.latlng.lat, event.latlng.lng);
                say(status.dataset.pinned);
            });
        });
    }

    // Coming back with the browser's Back button: make the button usable again.
    window.addEventListener('pageshow', function () { if (button) { button.disabled = false; } });
})();

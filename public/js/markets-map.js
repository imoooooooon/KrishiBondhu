/*
 | Market map (F12), markets.map. Needs Leaflet (public/vendor/leaflet/leaflet.js, loaded first).
 | - Each market from data-markets becomes a pin; its popup links to the market's page.
 | - Clicking the map, or "Use my location", sets the visitor's pin and fills "Find markets near here", which opens
 |   the nearby list (markets.index) for that point. Nothing is sent anywhere until that link is followed.
 | - Map pictures come from OpenStreetMap's tile server, with its required credit.
 | Without JavaScript the page lists the same markets instead (see markets/map.blade.php).
 */
(function () {
    'use strict';

    var element = document.querySelector('[data-market-map]');
    if (!element || !window.L) { return; }

    var status = document.querySelector('[data-map-status]');
    var near = document.querySelector('[data-map-near]');
    var locate = document.querySelector('[data-map-locate]');
    var markets = JSON.parse(element.dataset.markets || '[]');

    // Scroll-wheel zoom is off so the page scrolls past the map; use the + and − buttons or pinch to zoom.
    var map = L.map(element, { scrollWheelZoom: false });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(map);

    // Popups are built from text nodes, never from HTML strings, so a market name cannot inject markup.
    function popupFor(market) {
        var box = document.createElement('div');
        box.className = 'markets-map__popup';
        var link = document.createElement('a');
        link.href = market.url;
        link.textContent = market.name;
        var strong = document.createElement('strong');
        strong.appendChild(link);
        box.appendChild(strong);
        [market.area, market.groups].forEach(function (text) {
            if (!text) { return; }
            var line = document.createElement('span');
            line.textContent = text;
            box.appendChild(line);
        });
        return box;
    }

    var points = [];
    markets.forEach(function (market) {
        L.marker([market.lat, market.lng], { title: market.name, alt: market.name })
            .bindPopup(popupFor(market))
            .addTo(map);
        points.push([market.lat, market.lng]);
    });

    if (points.length) {
        map.fitBounds(points, { padding: [40, 40], maxZoom: 12 });
    } else {
        map.fitBounds([[20.6, 88.0], [26.6, 92.7]]); // Bangladesh
    }

    var you = null;
    function say(message) { if (status) { status.textContent = message; } }

    function choose(latlng) {
        if (you) {
            you.setLatLng(latlng);
        } else {
            you = L.circleMarker(latlng, { radius: 9, className: 'markets-map__you' })
                .bindTooltip(element.dataset.youLabel)
                .addTo(map);
        }
        if (near) {
            var url = new URL(element.dataset.nearUrl, window.location.href);
            url.searchParams.set('lat', latlng.lat.toFixed(5));
            url.searchParams.set('lng', latlng.lng.toFixed(5));
            near.href = url.toString();
            near.hidden = false;
        }
        say(status.dataset.chosen);
    }

    map.on('click', function (event) { choose(event.latlng); });

    if (element.dataset.youLat && element.dataset.youLng) {
        choose(L.latLng(parseFloat(element.dataset.youLat), parseFloat(element.dataset.youLng)));
    }

    if (locate) {
        locate.addEventListener('click', function () {
            if (!('geolocation' in navigator)) { say(status.dataset.unsupported); return; }
            locate.disabled = true;
            say(status.dataset.finding);
            navigator.geolocation.getCurrentPosition(function (position) {
                locate.disabled = false;
                var latlng = L.latLng(position.coords.latitude, position.coords.longitude);
                choose(latlng);
                map.setView(latlng, 11);
            }, function (error) {
                locate.disabled = false;
                say(error.code === error.PERMISSION_DENIED ? status.dataset.denied : status.dataset.failed);
            }, { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 });
        });
    }
})();

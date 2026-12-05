/*
 | Nearby markets (F12). Progressive enhancement only: the place search works without this file.
 | "Use my location" asks the browser for the visitor's position (the browser asks permission first), puts it in
 | the form's hidden lat/lng fields and sends the form. The position goes only to our page in the URL; it is
 | rounded on the server and never stored. Browsers allow this only on https:// pages or on localhost.
 */
(function () {
    'use strict';

    var form = document.querySelector('[data-location-form]');
    var button = form && form.querySelector('[data-use-location]');
    var status = form && form.querySelector('[data-location-status]');
    if (!form || !button || !status) { return; }

    function say(message) {
        status.textContent = message;
        status.hidden = false;
    }

    function setField(selector, value) {
        var input = form.querySelector(selector);
        if (input) { input.value = value; input.disabled = false; }
    }

    button.addEventListener('click', function () {
        if (!('geolocation' in navigator)) {
            say(status.dataset.unsupported);
            return;
        }

        button.disabled = true;
        say(status.dataset.finding);

        navigator.geolocation.getCurrentPosition(function (position) {
            setField('[data-location-lat]', position.coords.latitude.toFixed(5));
            setField('[data-location-lng]', position.coords.longitude.toFixed(5));
            setField('[data-location-place]', ''); // the server names the area, and the place box shows it
            var query = form.querySelector('[data-location-query]');
            if (query) { query.value = ''; } // a typed place would win over the position
            form.submit();
        }, function (error) {
            button.disabled = false;
            say(error.code === error.PERMISSION_DENIED ? status.dataset.denied : status.dataset.failed);
        }, { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 });
    });

    // Coming back with the browser's Back button: make the button usable again.
    window.addEventListener('pageshow', function () { button.disabled = false; });
})();

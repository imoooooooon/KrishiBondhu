{{--
    The visitor's chosen location as hidden fields, shared by markets.index (F12) and market-prices.compare (F13).
    Filled from PlaceSearchService::locate(). Without a location they are empty and disabled, so they are not sent;
    markets.js and price-compare.js fill and enable them when the browser's location or a map pin is used.
    $coordinates: [latitude, longitude] or null. $placeName: the name of that place, or null.
--}}
<input type="hidden" name="lat" value="{{ $coordinates[0] ?? '' }}" data-location-lat @disabled(! $coordinates)>
<input type="hidden" name="lng" value="{{ $coordinates[1] ?? '' }}" data-location-lng @disabled(! $coordinates)>
<input type="hidden" name="place" value="{{ $coordinates ? $placeName : '' }}" data-location-place @disabled(! $coordinates)>

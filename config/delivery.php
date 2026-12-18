<?php

/*
| Delivery and cost rates (F4), in taka. Amounts are strings so they are never turned into floats.
| Changing a rate affects new reviews only: an order keeps the costs its buyer confirmed.
*/
return [

    // Delivery by the farmer, the seller or a third party: 'base' covers the first 'base_kg' kilograms,
    // then 'per_kg' for every kilogram above that. Pickup and buyer-arranged delivery cost nothing here.
    'base_kg' => '10',
    'same_district' => ['base' => '80', 'per_kg' => '2'],
    'other_district' => ['base' => '150', 'per_kg' => '5'],

    // Added to the delivery charge when a third party (courier) delivers.
    'third_party_extra' => '50',

    // Packaging, for every kilogram, whatever the delivery type.
    'packaging_per_kg' => '1',

    // Platform charge, as a percentage of the goods subtotal.
    'platform_percent' => '1',

    // Estimated weight of one unit in kilograms. Only kg and tonne are exact.
    'unit_kg' => [
        'kg' => '1', 'tonne' => '1000', 'piece' => '1', 'litre' => '1', 'bag' => '50', 'packet' => '1', 'bottle' => '1',
    ],

];

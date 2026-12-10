<?php

/*
|--------------------------------------------------------------------------
| Shop defaults
|--------------------------------------------------------------------------
| Technical defaults for presentation and money handling. Business values
| that staff may change (store name, shipping fee, thresholds) live in the
| `settings` table and are read through the Setting module.
*/

return [

    // Time zone used to DISPLAY times and to decide which business day an
    // event belongs to. Storage is always UTC (config('app.timezone')).
    'display_timezone' => env('SHOP_DISPLAY_TIMEZONE', 'Asia/Ho_Chi_Minh'),

    'date_format' => 'd/m/Y',
    'datetime_format' => 'd/m/Y H:i',

    'currency' => [
        'code' => env('SHOP_CURRENCY', 'VND'),
        'symbol' => '₫',
        // Number of decimal places the currency uses. VND has none.
        'precision' => 0,
        'thousands_separator' => '.',
        'decimal_separator' => ',',
        'symbol_after_amount' => true,
    ],

];

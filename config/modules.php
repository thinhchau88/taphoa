<?php

/*
|--------------------------------------------------------------------------
| Business modules
|--------------------------------------------------------------------------
| Every entry is a directory under app/Modules. For each module the
| ModulesServiceProvider:
|   1. registers App\Modules\<Name>\Providers\<Name>ServiceProvider if it exists
|      (container bindings, event listeners, policies);
|   2. loads the route files that exist in app/Modules/<Name>/Routes
|      (storefront.php, admin.php, pos.php, webhook.php).
| A module needs neither a provider nor routes until it has something to
| register, so no empty boilerplate classes are required.
*/

return [

    'enabled' => [
        // Foundation
        'Setting', 'Auth', 'Admin', 'Role', 'Notification', 'Report',
        // Catalogue and parties
        'Category', 'Brand', 'Product', 'Customer', 'Supplier', 'Slider',
        // Commercial core
        'Pricing', 'Promotion', 'Inventory', 'Order', 'Payment', 'Credit',
        // Orchestration and channels
        'Sales', 'Cart', 'POS',
    ],

    // Route file => how it is mounted.
    'route_groups' => [
        'storefront' => ['middleware' => ['web'], 'prefix' => '', 'as' => ''],
        'admin' => ['middleware' => ['web'], 'prefix' => 'admin', 'as' => 'admin.'],
        'pos' => ['middleware' => ['web'], 'prefix' => 'pos', 'as' => 'pos.'],
        // Gateway callbacks: no session, no CSRF.
        'webhook' => ['middleware' => ['throttle:120,1'], 'prefix' => 'webhooks', 'as' => 'webhook.'],
    ],

];

<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Application-level routes
|--------------------------------------------------------------------------
| Business routes live in the modules (app/Modules/<Name>/Routes) and are
| mounted by ModulesServiceProvider. Only pages that belong to no module are
| declared here. GET /health is registered by the shared kernel and GET /up
| by the framework.
*/

// Home route is registered by Sales\Routes\storefront.php.

// Component previews for developers and design review. Never available in production.
if (app()->environment('local', 'testing')) {
    Route::view('/ui-kit/storefront', 'storefront.ui-kit')->name('ui-kit.storefront');
    Route::view('/ui-kit/admin', 'admin.ui-kit')->name('ui-kit.admin');
}

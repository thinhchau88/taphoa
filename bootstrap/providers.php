<?php

use App\Providers\AppServiceProvider;
use App\Shared\Modules\ModulesServiceProvider;
use App\Shared\SharedServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    // Registers each module's provider and routes (see config/modules.php).
    ModulesServiceProvider::class,
];

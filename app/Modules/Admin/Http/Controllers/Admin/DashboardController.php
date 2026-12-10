<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(): View
    {
        /** @var AuthorizableAdmin $admin */
        $admin = Auth::guard('admin')->user();

        return view('admin.dashboard', [
            'adminName' => $admin->adminName(),
            'isSuperAdmin' => $admin->isSuperAdmin(),
        ]);
    }
}

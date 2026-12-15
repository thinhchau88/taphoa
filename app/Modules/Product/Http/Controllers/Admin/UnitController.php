<?php

declare(strict_types=1);

namespace App\Modules\Product\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Product\Contracts\UnitCatalog;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class UnitController extends Controller
{
    public function __construct(
        private readonly UnitCatalog $units,
    ) {}

    public function index(): View
    {
        return view('admin.unit.index', [
            'units' => $this->units->listAll(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:50'],
            'symbol' => ['nullable', 'string', 'max:20'],
        ]);

        $unit = $this->units->create([
            'code' => isset($data['code']) ? (string) $data['code'] : null,
            'name' => (string) $data['name'],
            'symbol' => isset($data['symbol']) ? (string) $data['symbol'] : null,
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.units.index')
            ->with('success', "Đã thêm đơn vị tính {$unit->name} ({$unit->code}).");
    }

    public function update(Request $request, int $unitId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:50'],
            'symbol' => ['nullable', 'string', 'max:20'],
        ]);

        $unit = $this->units->update($unitId, [
            'code' => isset($data['code']) ? (string) $data['code'] : null,
            'name' => (string) $data['name'],
            'symbol' => isset($data['symbol']) ? (string) $data['symbol'] : null,
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.units.index')
            ->with('success', "Đã cập nhật đơn vị tính {$unit->name}.");
    }

    public function destroy(int $unitId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $this->units->delete($unitId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.units.index')
            ->with('success', 'Đã xóa đơn vị tính.');
    }
}
